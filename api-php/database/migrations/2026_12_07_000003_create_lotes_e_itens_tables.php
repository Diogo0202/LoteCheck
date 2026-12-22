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
        Schema::create('lotes_chamados', function (Blueprint $table) {
            $table->id();
            $table->string('codigo_id_chamado', 60)->unique();
            $table->foreignId('supervisor_id')->constrained('supervisores');
            $table->timestampTz('data_registro');
            $table->foreignId('criado_por')->constrained('users');
            $table->timestamps();
            $table->index('data_registro', 'idx_lotes_data');
        });

        Schema::create('itens_chamado', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lote_id')->constrained('lotes_chamados')->cascadeOnDelete();
            $table->integer('linha_planilha')->nullable();
            $table->string('matricula');
            $table->string('celula')->nullable();
            $table->date('data_atividade');
            $table->time('hora_inicio');
            $table->time('hora_fim');
            $table->foreignId('atividade_id')->constrained('catalogo_atividades');
            $table->text('motivo_ajuste')->nullable();
            $table->boolean('realizado')->default(true);
            $table->foreignId('motivo_recusa_id')->nullable()->constrained('motivos_recusa');
            $table->text('observacao')->nullable();
            $table->integer('versao')->default(1);
            $table->foreignId('atualizado_por')->nullable()->constrained('users');
            $table->timestamps();
            $table->index(['lote_id', 'realizado'], 'idx_itens_realizado');
        });
        DB::statement('ALTER TABLE itens_chamado ADD CONSTRAINT itens_chamado_realizado_motivo_check CHECK (realizado = (motivo_recusa_id IS NULL))');

        Schema::create('item_status_historico', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained('itens_chamado')->cascadeOnDelete();
            $table->integer('versao');
            $table->boolean('realizado_anterior');
            $table->boolean('realizado_novo');
            $table->foreignId('motivo_recusa_id')->nullable()->constrained('motivos_recusa');
            $table->text('observacao')->nullable();
            $table->foreignId('autor_id')->constrained('users');
            $table->timestampTz('ocorrido_em');
            $table->unique(['item_id', 'versao']);
        });

        Schema::create('outbox_events', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->string('aggregate_type');
            $table->string('aggregate_id');
            $table->string('type');
            $table->jsonb('payload');
            $table->timestampTz('occurred_at');
            $table->timestampTz('published_at')->nullable();
            $table->integer('attempts')->default(0);
            $table->text('last_error')->nullable();
        });
        DB::statement('CREATE INDEX idx_outbox_pendentes ON outbox_events (occurred_at) WHERE published_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('outbox_events');
        Schema::dropIfExists('item_status_historico');
        Schema::dropIfExists('itens_chamado');
        Schema::dropIfExists('lotes_chamados');
    }
};
