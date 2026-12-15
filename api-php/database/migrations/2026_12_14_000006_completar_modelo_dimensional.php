<?php

declare(strict_types=1);

use App\Domain\Auth\Clock;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Completa o star schema do DW para que o painel não precise consultar o OLTP:
 * - dim_data ganha trimestre, nome do mês e indicador de fim de semana;
 * - novas dimensões dim_usuario, dim_colaborador (SCD tipo 1) e dim_motivo_ajuste;
 * - fato_item_chamado ganha a data de registro do lote (role-playing de dim_data),
 *   o colaborador, o motivo do ajuste e o autor do lote;
 * - fato_status_evento ganha a data do evento, o autor e a FK do motivo de recusa.
 */
return new class extends Migration
{
    private const NOMES_DIA = "ARRAY['segunda','terça','quarta','quinta','sexta','sábado','domingo']";

    private const NOMES_MES = "ARRAY['janeiro','fevereiro','março','abril','maio','junho','julho','agosto','setembro','outubro','novembro','dezembro']";

    public function up(): void
    {
        // migrate:fresh só derruba o schema public; as dimensões novas precisam ser recriadas do zero.
        $this->removerDimensoesNovas();

        $this->completarDimData();
        $this->criarDimensoes();
        $this->completarFatoItem();
        $this->completarFatoStatus();
        $this->preencherHistorico();
    }

    public function down(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE dw.fato_status_evento
                DROP CONSTRAINT IF EXISTS fato_status_evento_motivo_key_fkey,
                DROP COLUMN IF EXISTS autor_key,
                DROP COLUMN IF EXISTS data_key
        SQL);
        DB::statement('DROP INDEX IF EXISTS dw.idx_fato_status_item');

        DB::statement(<<<'SQL'
            ALTER TABLE dw.fato_item_chamado
                DROP COLUMN IF EXISTS autor_key,
                DROP COLUMN IF EXISTS motivo_ajuste_key,
                DROP COLUMN IF EXISTS colaborador_key,
                DROP COLUMN IF EXISTS data_registro_key
        SQL);

        $this->removerDimensoesNovas();

        DB::statement(<<<'SQL'
            ALTER TABLE dw.dim_data
                DROP COLUMN IF EXISTS fim_de_semana,
                DROP COLUMN IF EXISTS nome_mes,
                DROP COLUMN IF EXISTS trimestre
        SQL);
    }

    private function removerDimensoesNovas(): void
    {
        DB::statement('DROP TABLE IF EXISTS dw.dim_motivo_ajuste CASCADE');
        DB::statement('DROP TABLE IF EXISTS dw.dim_colaborador CASCADE');
        DB::statement('DROP TABLE IF EXISTS dw.dim_usuario CASCADE');
    }

    private function completarDimData(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE dw.dim_data
                ADD COLUMN trimestre smallint,
                ADD COLUMN nome_mes varchar(20),
                ADD COLUMN fim_de_semana boolean
        SQL);

        DB::statement('UPDATE dw.dim_data SET '
            .'trimestre = extract(quarter FROM data)::smallint, '
            .'nome_mes = ('.self::NOMES_MES.')[mes], '
            .'fim_de_semana = dia_semana IN (6, 7)');

        DB::statement(<<<'SQL'
            ALTER TABLE dw.dim_data
                ALTER COLUMN trimestre SET NOT NULL,
                ALTER COLUMN nome_mes SET NOT NULL,
                ALTER COLUMN fim_de_semana SET NOT NULL
        SQL);
    }

    private function criarDimensoes(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE dw.dim_usuario (
                usuario_key serial PRIMARY KEY,
                usuario_id bigint NOT NULL UNIQUE,
                nome varchar NOT NULL
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE dw.dim_colaborador (
                colaborador_key serial PRIMARY KEY,
                matricula varchar NOT NULL UNIQUE,
                celula varchar NULL
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE dw.dim_motivo_ajuste (
                motivo_ajuste_key serial PRIMARY KEY,
                descricao_normalizada varchar NOT NULL UNIQUE,
                descricao varchar NOT NULL
            )
        SQL);
    }

    private function completarFatoItem(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE dw.fato_item_chamado
                ADD COLUMN data_registro_key int NULL REFERENCES dw.dim_data (data_key),
                ADD COLUMN colaborador_key int NULL REFERENCES dw.dim_colaborador (colaborador_key),
                ADD COLUMN motivo_ajuste_key int NULL REFERENCES dw.dim_motivo_ajuste (motivo_ajuste_key),
                ADD COLUMN autor_key int NULL REFERENCES dw.dim_usuario (usuario_key)
        SQL);
        DB::statement('CREATE INDEX idx_fato_item_data_registro ON dw.fato_item_chamado (data_registro_key)');
    }

    private function completarFatoStatus(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE dw.fato_status_evento
                ADD COLUMN data_key int NULL REFERENCES dw.dim_data (data_key),
                ADD COLUMN autor_key int NULL REFERENCES dw.dim_usuario (usuario_key),
                ADD CONSTRAINT fato_status_evento_motivo_key_fkey
                    FOREIGN KEY (motivo_key) REFERENCES dw.dim_motivo_recusa (motivo_key)
        SQL);
        DB::statement('CREATE INDEX idx_fato_status_item ON dw.fato_status_evento (item_id)');
    }

    /**
     * Fatos projetados antes desta migration recebem as novas chaves a partir do OLTP.
     */
    private function preencherHistorico(): void
    {
        $fuso = Clock::FUSO;

        DB::statement(<<<'SQL'
            INSERT INTO dw.dim_usuario (usuario_id, nome)
            SELECT id, nome FROM public.users
            ON CONFLICT (usuario_id) DO UPDATE SET nome = EXCLUDED.nome
        SQL);

        DB::statement(<<<'SQL'
            INSERT INTO dw.dim_colaborador (matricula, celula)
            SELECT DISTINCT ON (i.matricula) i.matricula, i.celula
            FROM public.itens_chamado i
            JOIN dw.fato_item_chamado f ON f.item_id = i.id
            ORDER BY i.matricula, (i.celula IS NULL), i.id DESC
        SQL);

        DB::statement(<<<'SQL'
            INSERT INTO dw.dim_motivo_ajuste (descricao_normalizada, descricao)
            SELECT DISTINCT ON (lower(m.descricao)) lower(m.descricao), m.descricao
            FROM (
                SELECT i.id, nullif(btrim(regexp_replace(i.motivo_ajuste, '[[:space:]]+', ' ', 'g')), '') AS descricao
                FROM public.itens_chamado i
                JOIN dw.fato_item_chamado f ON f.item_id = i.id
            ) m
            WHERE m.descricao IS NOT NULL
            ORDER BY lower(m.descricao), m.id
        SQL);

        $this->inserirDatas(<<<'SQL'
            SELECT DISTINCT (l.data_registro AT TIME ZONE ?)::date
            FROM public.lotes_chamados l
            JOIN public.itens_chamado i ON i.lote_id = l.id
            JOIN dw.fato_item_chamado f ON f.item_id = i.id
            UNION
            SELECT DISTINCT (s.ocorrido_em AT TIME ZONE ?)::date FROM dw.fato_status_evento s
        SQL, [$fuso, $fuso]);

        DB::statement(<<<'SQL'
            UPDATE dw.fato_item_chamado f
            SET data_registro_key = to_char((l.data_registro AT TIME ZONE ?)::date, 'YYYYMMDD')::int,
                colaborador_key = c.colaborador_key,
                motivo_ajuste_key = m.motivo_ajuste_key,
                autor_key = u.usuario_key
            FROM public.itens_chamado i
            JOIN public.lotes_chamados l ON l.id = i.lote_id
            JOIN dw.dim_colaborador c ON c.matricula = i.matricula
            LEFT JOIN dw.dim_usuario u ON u.usuario_id = l.criado_por
            LEFT JOIN dw.dim_motivo_ajuste m ON m.descricao_normalizada
                = lower(nullif(btrim(regexp_replace(i.motivo_ajuste, '[[:space:]]+', ' ', 'g')), ''))
            WHERE f.item_id = i.id
        SQL, [$fuso]);

        DB::statement(<<<'SQL'
            UPDATE dw.fato_status_evento s
            SET data_key = to_char((s.ocorrido_em AT TIME ZONE ?)::date, 'YYYYMMDD')::int,
                autor_key = (SELECT u.usuario_key FROM dw.dim_usuario u WHERE u.usuario_id = s.autor_id)
        SQL, [$fuso]);
    }

    /**
     * @param  list<string>  $bindings
     */
    private function inserirDatas(string $consultaDatas, array $bindings): void
    {
        DB::statement(
            'INSERT INTO dw.dim_data (data_key, data, dia_semana, nome_dia, semana, mes, ano, trimestre, nome_mes, fim_de_semana) '
            ."SELECT to_char(d, 'YYYYMMDD')::int, d, extract(isodow FROM d)::smallint, "
            .'('.self::NOMES_DIA.')[extract(isodow FROM d)::int], '
            .'extract(week FROM d)::smallint, extract(month FROM d)::smallint, extract(year FROM d)::smallint, '
            .'extract(quarter FROM d)::smallint, ('.self::NOMES_MES.')[extract(month FROM d)::int], '
            .'extract(isodow FROM d) IN (6, 7) '
            ."FROM ({$consultaDatas}) AS datas(d) "
            .'WHERE d IS NOT NULL '
            .'ON CONFLICT (data_key) DO NOTHING',
            $bindings,
        );
    }
};
