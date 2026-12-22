<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS unaccent');
        DB::statement('CREATE EXTENSION IF NOT EXISTS pgcrypto');

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION public.normalizar_texto(texto text)
            RETURNS text
            LANGUAGE sql IMMUTABLE PARALLEL SAFE STRICT
            AS $$
                SELECT upper(regexp_replace(trim(public.unaccent('public.unaccent'::regdictionary, texto)), '\s+', ' ', 'g'))
            $$
        SQL);

        DB::statement('CREATE SCHEMA IF NOT EXISTS dw');
    }

    public function down(): void
    {
        // Extensões e função são compartilhadas (também criadas pelo init do docker): não removidas.
        // O schema dw é esvaziado pelas migrations de DW; só removido se estiver vazio.
        DB::statement('DROP SCHEMA IF EXISTS dw RESTRICT');
    }
};
