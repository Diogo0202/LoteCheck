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
        Schema::table('lotes_chamados', function (Blueprint $table): void {
            $table->string('nome_planilha')->nullable();
            $table->index('criado_por');
        });

        DB::statement('ALTER TABLE itens_chamado ALTER COLUMN hora_inicio DROP NOT NULL,
            ALTER COLUMN hora_fim DROP NOT NULL, ALTER COLUMN atividade_id DROP NOT NULL,
            ADD CONSTRAINT itens_chamado_intervalo_completo CHECK ((hora_inicio IS NULL) = (hora_fim IS NULL))');
        DB::statement('ALTER TABLE dw.fato_item_chamado ALTER COLUMN atividade_key DROP NOT NULL,
            ALTER COLUMN duracao_min DROP NOT NULL');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE dw.fato_item_chamado ALTER COLUMN atividade_key SET NOT NULL,
            ALTER COLUMN duracao_min SET NOT NULL');
        DB::statement('ALTER TABLE itens_chamado ALTER COLUMN hora_inicio SET NOT NULL,
            ALTER COLUMN hora_fim SET NOT NULL, ALTER COLUMN atividade_id SET NOT NULL,
            DROP CONSTRAINT itens_chamado_intervalo_completo');

        Schema::table('lotes_chamados', function (Blueprint $table): void {
            $table->dropIndex(['criado_por']);
            $table->dropColumn('nome_planilha');
        });
    }
};
