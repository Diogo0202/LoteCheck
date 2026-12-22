<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE SCHEMA IF NOT EXISTS dw');

        // migrate:fresh só derruba tabelas do schema public; limpa o dw para ser idempotente.
        $this->down();

        DB::statement(<<<'SQL'
            CREATE TABLE dw.dim_data (
                data_key int PRIMARY KEY,
                data date NOT NULL UNIQUE,
                dia_semana smallint NOT NULL,
                nome_dia varchar(20) NOT NULL,
                semana smallint NOT NULL,
                mes smallint NOT NULL,
                ano smallint NOT NULL
            )
        SQL);

        DB::statement(<<<'SQL'
            INSERT INTO dw.dim_data (data_key, data, dia_semana, nome_dia, semana, mes, ano)
            SELECT
                to_char(d, 'YYYYMMDD')::int,
                d::date,
                extract(isodow FROM d)::smallint,
                (ARRAY['segunda','terça','quarta','quinta','sexta','sábado','domingo'])[extract(isodow FROM d)::int],
                extract(week FROM d)::smallint,
                extract(month FROM d)::smallint,
                extract(year FROM d)::smallint
            FROM generate_series('2024-01-01'::date, '2030-12-31'::date, interval '1 day') AS d
        SQL);

        DB::statement('CREATE TABLE dw.dim_supervisor (supervisor_key serial PRIMARY KEY, supervisor_id int NOT NULL UNIQUE, nome varchar NOT NULL)');
        DB::statement('CREATE TABLE dw.dim_atividade (atividade_key serial PRIMARY KEY, atividade_id int NOT NULL UNIQUE, nome varchar NOT NULL)');
        DB::statement('CREATE TABLE dw.dim_motivo_recusa (motivo_key serial PRIMARY KEY, motivo_recusa_id int NOT NULL UNIQUE, descricao varchar NOT NULL)');

        DB::statement(<<<'SQL'
            CREATE TABLE dw.fato_item_chamado (
                item_id bigint PRIMARY KEY,
                lote_codigo varchar NOT NULL,
                data_key int NOT NULL REFERENCES dw.dim_data (data_key),
                supervisor_key int NOT NULL REFERENCES dw.dim_supervisor (supervisor_key),
                atividade_key int NOT NULL REFERENCES dw.dim_atividade (atividade_key),
                motivo_key int NULL REFERENCES dw.dim_motivo_recusa (motivo_key),
                realizado boolean NOT NULL,
                versao int NOT NULL,
                duracao_min int NOT NULL,
                flag_menor_5min boolean NOT NULL
            )
        SQL);
        DB::statement('CREATE INDEX idx_fato_item_data ON dw.fato_item_chamado (data_key)');
        DB::statement('CREATE INDEX idx_fato_item_supervisor ON dw.fato_item_chamado (supervisor_key)');

        DB::statement(<<<'SQL'
            CREATE TABLE dw.fato_status_evento (
                event_id uuid PRIMARY KEY,
                item_id bigint NOT NULL,
                versao int NOT NULL,
                realizado boolean NOT NULL,
                motivo_key int NULL,
                autor_id bigint NOT NULL,
                ocorrido_em timestamptz NOT NULL
            )
        SQL);

        DB::statement('CREATE TABLE dw.processed_events (event_id uuid PRIMARY KEY, processed_at timestamptz NOT NULL DEFAULT now())');
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS dw.processed_events');
        DB::statement('DROP TABLE IF EXISTS dw.fato_status_evento');
        DB::statement('DROP TABLE IF EXISTS dw.fato_item_chamado');
        DB::statement('DROP TABLE IF EXISTS dw.dim_motivo_recusa');
        DB::statement('DROP TABLE IF EXISTS dw.dim_atividade');
        DB::statement('DROP TABLE IF EXISTS dw.dim_supervisor');
        DB::statement('DROP TABLE IF EXISTS dw.dim_data');
    }
};
