<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->text('totp_segredo')->nullable();
            $table->unsignedBigInteger('totp_ultimo_passo')->nullable();
            $table->unsignedBigInteger('segundo_fator_versao')->default(0);
            $table->char('ativacao_hash', 64)->nullable();
            $table->timestampTz('ativacao_expira_em')->nullable();
            $table->json('recuperacao_hashes')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn([
                'totp_segredo', 'totp_ultimo_passo', 'segundo_fator_versao',
                'ativacao_hash', 'ativacao_expira_em', 'recuperacao_hashes',
            ]);
        });
    }
};
