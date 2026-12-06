<?php

declare(strict_types=1);

namespace App\Infrastructure\Projections;

use DateTimeImmutable;
use InvalidArgumentException;
use Illuminate\Support\Facades\DB;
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

    public function sincronizarData(string $data): int
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $data);
        if ($date === false || $date->format('Y-m-d') !== $data) {
            throw new InvalidArgumentException("Data de atividade inválida: {$data}");
        }

        $result = DB::selectOne(<<<'SQL'
            INSERT INTO dw.dim_data (data_key, data, dia_semana, nome_dia, semana, mes, ano)
            SELECT
                to_char(?::date, 'YYYYMMDD')::int,
                ?::date,
                extract(isodow FROM ?::date)::smallint,
                (ARRAY['segunda','terça','quarta','quinta','sexta','sábado','domingo'])[extract(isodow FROM ?::date)::int],
                extract(week FROM ?::date)::smallint,
                extract(month FROM ?::date)::smallint,
                extract(year FROM ?::date)::smallint
            ON CONFLICT (data_key) DO UPDATE SET
                data = EXCLUDED.data,
                dia_semana = EXCLUDED.dia_semana,
                nome_dia = EXCLUDED.nome_dia,
                semana = EXCLUDED.semana,
                mes = EXCLUDED.mes,
                ano = EXCLUDED.ano
            RETURNING data_key
        SQL, array_fill(0, 7, $data));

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
