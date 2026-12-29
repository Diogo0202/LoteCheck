<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // O outbox recebe a matrícula já cifrada e o HMAC do item original.
        DB::statement(<<<'SQL'
            WITH eventos_corrigidos AS (
                SELECT o.id, jsonb_agg(
                    CASE WHEN i.id IS NULL THEN item.dados - 'matricula'
                        ELSE (item.dados - 'matricula') || jsonb_build_object(
                            'matricula_cifrada', i.matricula, 'matricula_hmac', i.matricula_hmac
                        )
                    END ORDER BY item.posicao
                ) AS itens
                FROM public.outbox_events o
                CROSS JOIN LATERAL jsonb_array_elements(
                    CASE WHEN jsonb_typeof(o.payload->'itens') = 'array' THEN o.payload->'itens'
                        ELSE '[]'::jsonb END
                ) WITH ORDINALITY AS item(dados, posicao)
                LEFT JOIN public.itens_chamado i
                    ON i.id = CASE WHEN pg_input_is_valid(item.dados->>'item_id', 'bigint')
                        THEN (item.dados->>'item_id')::bigint END
                    AND i.lote_id::text = o.aggregate_id
                    AND item.dados->>'matricula_cifrada' IS NULL
                    AND item.dados->>'matricula_hmac' IS NULL
                WHERE o.type = 'LoteRegistrado' AND o.aggregate_type = 'lote'
                    AND jsonb_path_exists(o.payload, '$.itens[*] ? (!exists(@.matricula_hmac) || @.matricula_hmac == null)')
                GROUP BY o.id
            )
            UPDATE public.outbox_events o
            SET payload = jsonb_set(o.payload, '{itens}', e.itens)
            FROM eventos_corrigidos e
            WHERE o.id = e.id
        SQL);

        // Fatos já publicados são corrigidos sem reprocessar os estados de auditoria.
        DB::statement(<<<'SQL'
            INSERT INTO dw.dim_colaborador (matricula, matricula_hmac, celula)
            SELECT DISTINCT ON (i.matricula_hmac) i.matricula, i.matricula_hmac, nullif(btrim(i.celula), '')
            FROM dw.fato_item_chamado f
            JOIN public.itens_chamado i ON i.id = f.item_id
            JOIN public.lotes_chamados l ON l.id = i.lote_id AND l.codigo_id_chamado = f.lote_codigo
            WHERE f.colaborador_key IS NULL
            ORDER BY i.matricula_hmac, (nullif(btrim(i.celula), '') IS NULL),
                f.data_registro_key DESC NULLS LAST, i.id DESC
            ON CONFLICT (matricula_hmac) DO NOTHING
        SQL);

        DB::statement(<<<'SQL'
            UPDATE dw.fato_item_chamado f
            SET colaborador_key = c.colaborador_key
            FROM public.itens_chamado i
            JOIN public.lotes_chamados l ON l.id = i.lote_id
            JOIN dw.dim_colaborador c ON c.matricula_hmac = i.matricula_hmac
            WHERE f.item_id = i.id AND f.lote_codigo = l.codigo_id_chamado AND f.colaborador_key IS NULL
        SQL);

        $nomeWorker = config('database.worker_username');
        if (is_string($nomeWorker) && $nomeWorker !== '') {
            $papel = DB::selectOne('SELECT quote_ident(rolname) AS identificador FROM pg_roles WHERE rolname = ?', [$nomeWorker]);
            if ($papel !== null) {
                DB::statement("GRANT SELECT (id, lote_id) ON public.itens_chamado TO {$papel->identificador}");
                DB::statement("GRANT SELECT (id, codigo_id_chamado) ON public.lotes_chamados TO {$papel->identificador}");
            }
        }
    }

    public function down(): void
    {
        // Preserva as matrículas recuperadas. O formato também vale na revisão anterior.
    }
};
