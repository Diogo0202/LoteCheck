<?php

declare(strict_types=1);

namespace App\Infrastructure\Projections;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

final class DimensaoSync
{
    public function sincronizarSupervisor(int $supervisorId): int
    {
        $result = DB::selectOne(<<<'SQL'
            INSERT INTO dw.dim_supervisor (supervisor_id, nome)
            SELECT id, nome FROM public.supervisores WHERE id = ?
            ON CONFLICT (supervisor_id) DO UPDATE SET nome = EXCLUDED.nome
            RETURNING supervisor_key
        SQL, [$supervisorId]);

        return $this->chave($result?->supervisor_key, 'supervisor', $supervisorId);
    }

    public function sincronizarAtividade(int $atividadeId): int
    {
        $result = DB::selectOne(<<<'SQL'
            INSERT INTO dw.dim_atividade (atividade_id, nome)
            SELECT id, nome FROM public.catalogo_atividades WHERE id = ?
            ON CONFLICT (atividade_id) DO UPDATE SET nome = EXCLUDED.nome
            RETURNING atividade_key
        SQL, [$atividadeId]);

        return $this->chave($result?->atividade_key, 'atividade', $atividadeId);
    }

    public function sincronizarMotivo(int $motivoId): int
    {
        $result = DB::selectOne(<<<'SQL'
            INSERT INTO dw.dim_motivo_recusa (motivo_recusa_id, descricao)
            SELECT id, descricao FROM public.motivos_recusa WHERE id = ?
            ON CONFLICT (motivo_recusa_id) DO UPDATE SET descricao = EXCLUDED.descricao
            RETURNING motivo_key
        SQL, [$motivoId]);

        return $this->chave($result?->motivo_key, 'motivo de recusa', $motivoId);
    }

    /**
     * O autor é atributo descritivo: se o usuário já não existe no OLTP, o fato fica sem autor
     * em vez de travar a projeção do evento.
     */
    public function sincronizarUsuario(int $usuarioId): ?int
    {
        $result = DB::selectOne(<<<'SQL'
            INSERT INTO dw.dim_usuario (usuario_id, nome)
            SELECT id, nome FROM public.users WHERE id = ?
            ON CONFLICT (usuario_id) DO UPDATE SET nome = EXCLUDED.nome
            RETURNING usuario_key
        SQL, [$usuarioId]);

        if ($result !== null) {
            return (int) $result->usuario_key;
        }

        $existente = DB::selectOne('SELECT usuario_key FROM dw.dim_usuario WHERE usuario_id = ?', [$usuarioId]);

        return $existente === null ? null : (int) $existente->usuario_key;
    }

    /**
     * SCD tipo 1: a célula mais recente informada substitui a anterior; célula vazia não apaga a conhecida.
     */
    public function sincronizarColaborador(string $matriculaCifrada, string $matriculaHmac, ?string $celula): int
    {
        if (trim($matriculaCifrada) === '') {
            throw new InvalidArgumentException('A matrícula cifrada do colaborador não pode ser vazia.');
        }
        if (preg_match('/^[0-9a-f]{64}$/', $matriculaHmac) !== 1) {
            throw new InvalidArgumentException('O índice da matrícula deve ser um HMAC-SHA256 em hexadecimal.');
        }
        $celula = $celula === null || trim($celula) === '' ? null : trim($celula);

        $result = DB::selectOne(<<<'SQL'
            INSERT INTO dw.dim_colaborador (matricula, matricula_hmac, celula)
            VALUES (?, ?, ?)
            ON CONFLICT (matricula_hmac) DO UPDATE
                SET celula = coalesce(EXCLUDED.celula, dw.dim_colaborador.celula)
            RETURNING colaborador_key
        SQL, [$matriculaCifrada, $matriculaHmac, $celula]);

        if ($result === null) {
            throw new RuntimeException('Não foi possível sincronizar o colaborador.');
        }

        return (int) $result->colaborador_key;
    }

    /**
     * Agrupa variações de espaço e caixa do texto livre da planilha; a primeira grafia vira a descrição.
     */
    public function sincronizarMotivoAjuste(?string $motivo): ?int
    {
        if ($motivo === null) {
            return null;
        }

        $result = DB::selectOne(<<<'SQL'
            WITH entrada AS (
                SELECT nullif(btrim(regexp_replace(?, '[[:space:]]+', ' ', 'g')), '') AS descricao
            )
            INSERT INTO dw.dim_motivo_ajuste (descricao_normalizada, descricao)
            SELECT lower(descricao), descricao FROM entrada WHERE descricao IS NOT NULL
            ON CONFLICT (descricao_normalizada) DO UPDATE SET descricao = dw.dim_motivo_ajuste.descricao
            RETURNING motivo_ajuste_key
        SQL, [$motivo]);

        return $result === null ? null : (int) $result->motivo_ajuste_key;
    }

    public function sincronizarData(string $data): int
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $data);
        if ($date === false || $date->format('Y-m-d') !== $data) {
            throw new InvalidArgumentException("Data inválida para a dimensão de data: {$data}");
        }

        $result = DB::selectOne(<<<'SQL'
            WITH entrada AS (SELECT CAST(? AS date) AS d)
            INSERT INTO dw.dim_data (data_key, data, dia_semana, nome_dia, semana, mes, ano, trimestre, nome_mes, fim_de_semana)
            SELECT
                to_char(d, 'YYYYMMDD')::int,
                d,
                extract(isodow FROM d)::smallint,
                (ARRAY['segunda','terça','quarta','quinta','sexta','sábado','domingo'])[extract(isodow FROM d)::int],
                extract(week FROM d)::smallint,
                extract(month FROM d)::smallint,
                extract(year FROM d)::smallint,
                extract(quarter FROM d)::smallint,
                (ARRAY['janeiro','fevereiro','março','abril','maio','junho','julho','agosto','setembro','outubro','novembro','dezembro'])[extract(month FROM d)::int],
                extract(isodow FROM d) IN (6, 7)
            FROM entrada
            ON CONFLICT (data_key) DO UPDATE SET
                data = EXCLUDED.data,
                dia_semana = EXCLUDED.dia_semana,
                nome_dia = EXCLUDED.nome_dia,
                semana = EXCLUDED.semana,
                mes = EXCLUDED.mes,
                ano = EXCLUDED.ano,
                trimestre = EXCLUDED.trimestre,
                nome_mes = EXCLUDED.nome_mes,
                fim_de_semana = EXCLUDED.fim_de_semana
            RETURNING data_key
        SQL, [$data]);

        if ($result === null) {
            throw new RuntimeException("Não foi possível sincronizar a dimensão de data {$data}.");
        }

        return (int) $result->data_key;
    }

    private function chave(mixed $value, string $dimensao, int $id): int
    {
        if ($value === null) {
            throw new RuntimeException("{$dimensao} {$id} não existe no OLTP.");
        }

        return (int) $value;
    }
}
