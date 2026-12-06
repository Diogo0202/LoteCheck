<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supervisores', function (Blueprint $table) {
            $table->id();
            $table->string('nome')->unique();
            $table->boolean('ativo')->default(true);
            $table->timestamps();
        });
        DB::statement('ALTER TABLE supervisores ADD COLUMN nome_normalizado varchar GENERATED ALWAYS AS (public.normalizar_texto(nome)) STORED');
        DB::statement('ALTER TABLE supervisores ADD CONSTRAINT supervisores_nome_normalizado_unique UNIQUE (nome_normalizado)');

        Schema::create('catalogo_atividades', function (Blueprint $table) {
            $table->id();
            $table->string('nome')->unique();
            $table->timestamps();
        });
        DB::statement('ALTER TABLE catalogo_atividades ADD COLUMN nome_normalizado varchar GENERATED ALWAYS AS (public.normalizar_texto(nome)) STORED');
        DB::statement('ALTER TABLE catalogo_atividades ADD CONSTRAINT catalogo_atividades_nome_normalizado_unique UNIQUE (nome_normalizado)');

        Schema::create('motivos_recusa', function (Blueprint $table) {
            $table->id();
            $table->string('descricao')->unique();
            $table->timestamps();
        });
        DB::statement('ALTER TABLE motivos_recusa ADD COLUMN descricao_normalizada varchar GENERATED ALWAYS AS (public.normalizar_texto(descricao)) STORED');
        DB::statement('ALTER TABLE motivos_recusa ADD CONSTRAINT motivos_recusa_descricao_normalizada_unique UNIQUE (descricao_normalizada)');
    }

    public function down(): void
    {
        Schema::dropIfExists('motivos_recusa');
        Schema::dropIfExists('catalogo_atividades');
        Schema::dropIfExists('supervisores');
    }
};
