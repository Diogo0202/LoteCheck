<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

final class DashboardQueryBuilder
{
    public function solicitacoes(): string
    {
        return <<<'SQL'
            WITH pedidos AS (
                SELECT f.lote_codigo, f.colaborador_key, f.supervisor_key, f.autor_key, f.motivo_ajuste_key,
                       dr.data
                FROM dw.fato_item_chamado f
                JOIN dw.dim_data dr ON dr.data_key = f.data_registro_key
                WHERE dr.data BETWEEN CAST(? AS date) AND CAST(? AS date)
                    AND f.colaborador_key IS NOT NULL
            ), dia_recorde AS (
                SELECT data, count(DISTINCT (lote_codigo, colaborador_key))::int AS total_matriculas
                FROM pedidos
                GROUP BY data
                ORDER BY total_matriculas DESC, data ASC
                LIMIT 1
            ), motivos_por_dia AS (
                SELECT p.data, m.descricao AS motivo,
                       count(DISTINCT (p.lote_codigo, p.colaborador_key))::int AS total_matriculas
                FROM pedidos p
                JOIN dw.dim_motivo_ajuste m ON m.motivo_ajuste_key = p.motivo_ajuste_key
                GROUP BY GROUPING SETS ((p.data, m.motivo_ajuste_key, m.descricao), (m.motivo_ajuste_key, m.descricao))
            ), supervisores_por_volume AS (
                SELECT s.supervisor_id AS id, s.nome,
                       count(DISTINCT (p.lote_codigo, p.colaborador_key))::int AS total_matriculas
                FROM pedidos p
                JOIN dw.dim_supervisor s ON s.supervisor_key = p.supervisor_key
                GROUP BY s.supervisor_id, s.nome
                ORDER BY total_matriculas DESC, s.nome ASC, s.supervisor_id ASC
                LIMIT 5
            ), autor_lider AS (
                SELECT u.usuario_id AS id, u.nome,
                       count(DISTINCT (p.lote_codigo, p.colaborador_key))::int AS total_matriculas
                FROM pedidos p
                JOIN dw.dim_usuario u ON u.usuario_key = p.autor_key
                GROUP BY u.usuario_id, u.nome
                ORDER BY total_matriculas DESC, u.nome ASC, u.usuario_id ASC
                LIMIT 1
            )
            SELECT
                (SELECT count(DISTINCT (lote_codigo, colaborador_key))::int FROM pedidos) AS total_matriculas,
                (SELECT row_to_json(d) FROM dia_recorde d) AS dia_recorde,
                (SELECT json_build_object('motivo', m.motivo, 'total_matriculas', m.total_matriculas)
                 FROM motivos_por_dia m JOIN dia_recorde d USING (data)
                 ORDER BY m.total_matriculas DESC, m.motivo ASC LIMIT 1) AS motivo_dia_recorde,
                (SELECT json_build_object('motivo', m.motivo, 'total_matriculas', m.total_matriculas)
                 FROM motivos_por_dia m WHERE m.data IS NULL
                 ORDER BY m.total_matriculas DESC, m.motivo ASC LIMIT 1) AS motivo_lider,
                (SELECT array_to_json(ARRAY(SELECT row_to_json(s) FROM supervisores_por_volume s
                 ORDER BY s.total_matriculas DESC, s.nome ASC, s.id ASC))) AS supervisores,
                (SELECT row_to_json(a) FROM autor_lider a) AS autor_lider
        SQL;
    }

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
