<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

final class DashboardQueryBuilder
{
    public function evolucaoDiaria(): string
    {
        return <<<'SQL'
            WITH datas AS (
                SELECT
                    d::date AS data,
                    extract(isodow FROM d)::smallint AS dia_semana,
                    (ARRAY['segunda','terça','quarta','quinta','sexta','sábado','domingo'])[extract(isodow FROM d)::int] AS nome_dia
                FROM generate_series(CAST(? AS date), CAST(? AS date), interval '1 day') d
            ), totais AS (
                SELECT
                    d.data,
                    d.dia_semana,
                    d.nome_dia,
                    count(f.item_id)::int AS total_itens,
                    count(f.item_id) FILTER (WHERE f.realizado)::int AS realizados,
                    count(f.item_id) FILTER (WHERE NOT f.realizado)::int AS recusados
                FROM datas d
                LEFT JOIN dw.fato_item_chamado f ON f.data_key = to_char(d.data, 'YYYYMMDD')::int
                GROUP BY d.data, d.dia_semana, d.nome_dia
            )
            SELECT data, dia_semana, nome_dia, total_itens, realizados, recusados
            FROM totais
            ORDER BY data
        SQL;
    }

    public function totaisPorDiaSemana(): string
    {
        return <<<'SQL'
            WITH datas AS (
                SELECT
                    d::date AS data,
                    extract(isodow FROM d)::smallint AS dia_semana,
                    (ARRAY['segunda','terça','quarta','quinta','sexta','sábado','domingo'])[extract(isodow FROM d)::int] AS nome_dia
                FROM generate_series(CAST(? AS date), CAST(? AS date), interval '1 day') d
            ), totais AS (
                SELECT
                    calendario.dia_semana,
                    count(f.item_id)::int AS total_itens,
                    count(f.item_id) FILTER (WHERE f.realizado)::int AS realizados,
                    count(f.item_id) FILTER (WHERE NOT f.realizado)::int AS recusados
                FROM datas calendario
                LEFT JOIN dw.fato_item_chamado f
                    ON f.data_key = to_char(calendario.data, 'YYYYMMDD')::int
                GROUP BY calendario.dia_semana
            )
            SELECT d.dia_semana, d.nome_dia,
                   coalesce(t.total_itens, 0)::int AS total_itens,
                   coalesce(t.realizados, 0)::int AS realizados,
                   coalesce(t.recusados, 0)::int AS recusados
            FROM (VALUES
                (1, 'segunda'), (2, 'terça'), (3, 'quarta'), (4, 'quinta'),
                (5, 'sexta'), (6, 'sábado'), (7, 'domingo')
            ) AS d(dia_semana, nome_dia)
            LEFT JOIN totais t USING (dia_semana)
            ORDER BY d.dia_semana
        SQL;
    }

    public function rankingSupervisores(): string
    {
        return <<<'SQL'
            SELECT
                s.supervisor_id,
                s.nome,
                count(f.item_id)::int AS total_itens,
                count(f.item_id) FILTER (WHERE f.realizado)::int AS realizados,
                count(f.item_id) FILTER (WHERE NOT f.realizado)::int AS recusados,
                round(100.0 * count(f.item_id) FILTER (WHERE f.realizado)
                    / nullif(count(f.item_id), 0), 2) AS taxa_realizacao
            FROM dw.dim_supervisor s
            JOIN dw.fato_item_chamado f ON f.supervisor_key = s.supervisor_key
            JOIN dw.dim_data d ON d.data_key = f.data_key
            WHERE d.data BETWEEN CAST(? AS date) AND CAST(? AS date)
            GROUP BY s.supervisor_id, s.nome
            ORDER BY taxa_realizacao DESC, realizados DESC, s.nome ASC, s.supervisor_id ASC
        SQL;
    }

    public function atividadeTopRealizada(): string
    {
        return <<<'SQL'
            SELECT a.atividade_id, a.nome,
                   count(*)::int AS total_itens,
                   count(*) FILTER (WHERE f.flag_menor_5min)::int AS menores_5_minutos
            FROM dw.fato_item_chamado f
            JOIN dw.dim_atividade a ON a.atividade_key = f.atividade_key
            JOIN dw.dim_data d ON d.data_key = f.data_key
            WHERE d.data BETWEEN CAST(? AS date) AND CAST(? AS date)
              AND f.realizado = true
            GROUP BY a.atividade_id, a.nome
            ORDER BY total_itens DESC, a.nome ASC, a.atividade_id ASC
            LIMIT 5
        SQL;
    }

    public function motivoTopRecusa(): string
    {
        return <<<'SQL'
            SELECT m.motivo_recusa_id, m.descricao,
                   count(*)::int AS total_itens
            FROM dw.fato_item_chamado f
            JOIN dw.dim_motivo_recusa m ON m.motivo_key = f.motivo_key
            JOIN dw.dim_data d ON d.data_key = f.data_key
            WHERE d.data BETWEEN CAST(? AS date) AND CAST(? AS date)
              AND f.realizado = false
            GROUP BY m.motivo_recusa_id, m.descricao
            ORDER BY total_itens DESC, m.descricao ASC, m.motivo_recusa_id ASC
            LIMIT 1
        SQL;
    }

    public function diaRecorde(): string
    {
        return <<<'SQL'
            SELECT d.data::date, d.dia_semana, d.nome_dia,
                   count(*)::int AS total_itens
            FROM dw.fato_item_chamado f
            JOIN dw.dim_data d ON d.data_key = f.data_key
            WHERE d.data BETWEEN CAST(? AS date) AND CAST(? AS date)
            GROUP BY d.data, d.dia_semana, d.nome_dia
            ORDER BY total_itens DESC, d.data ASC
            LIMIT 1
        SQL;
    }

    public function totaisGerais(): string
    {
        return <<<'SQL'
            SELECT
                count(*)::int AS total_itens,
                count(*) FILTER (WHERE f.realizado)::int AS realizados,
                count(*) FILTER (WHERE NOT f.realizado)::int AS recusados,
                coalesce(round(100.0 * count(*) FILTER (WHERE f.realizado)
                    / nullif(count(*), 0), 2), 0.0) AS taxa_realizacao
            FROM dw.fato_item_chamado f
            JOIN dw.dim_data d ON d.data_key = f.data_key
            WHERE d.data BETWEEN CAST(? AS date) AND CAST(? AS date)
        SQL;
    }

    public function supervisorExiste(): string
    {
        return 'SELECT supervisor_id, nome FROM dw.dim_supervisor WHERE supervisor_id = ?';
    }

    public function historicoLotes(): string
    {
        return <<<'SQL'
            SELECT
                f.lote_codigo AS codigo,
                min(d.data)::date AS data_inicio,
                max(d.data)::date AS data_fim,
                count(*)::int AS total_itens,
                count(*) FILTER (WHERE f.realizado)::int AS realizados,
                count(*) FILTER (WHERE NOT f.realizado)::int AS recusados,
                coalesce(round(100.0 * count(*) FILTER (WHERE f.realizado)
                    / nullif(count(*), 0), 2), 0.0) AS taxa_realizacao
            FROM dw.fato_item_chamado f
            JOIN dw.dim_data d ON d.data_key = f.data_key
            JOIN dw.dim_supervisor s ON s.supervisor_key = f.supervisor_key
            WHERE s.supervisor_id = ?
              AND d.data BETWEEN CAST(? AS date) AND CAST(? AS date)
            GROUP BY f.lote_codigo
            ORDER BY data_fim DESC, codigo ASC
        SQL;
    }
}
