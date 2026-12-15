<?php

declare(strict_types=1);

use App\Infrastructure\Protecao\CifraDeCampo;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

function criarItemBase(?int $motivoId, bool $realizado): void
{
    $user = User::factory()->create();
    $supId = DB::table('supervisores')->insertGetId(['nome' => 'Sup '.uniqid()]);
    $atvId = DB::table('catalogo_atividades')->insertGetId(['nome' => 'Atv '.uniqid()]);
    $loteId = DB::table('lotes_chamados')->insertGetId([
        'codigo_id_chamado' => 'CH-'.uniqid(),
        'supervisor_id' => $supId,
        'data_registro' => now(),
        'criado_por' => $user->id,
    ]);

    DB::table('itens_chamado')->insert([
        'lote_id' => $loteId,
        'matricula' => app(CifraDeCampo::class)->cifrar('123'),
        'matricula_hmac' => app(CifraDeCampo::class)->indice('123'),
        'data_atividade' => '2025-01-10',
        'hora_inicio' => '08:00:00',
        'hora_fim' => '09:00:00',
        'atividade_id' => $atvId,
        'realizado' => $realizado,
        'motivo_recusa_id' => $motivoId,
    ]);
}

it('rejeita atividade duplicada após normalização (acento, caixa, espaço)', function () {
    DB::table('catalogo_atividades')->insert(['nome' => 'orientação']);

    expect(fn () => DB::table('catalogo_atividades')->insert(['nome' => 'ORIENTACAO ']))
        ->toThrow(QueryException::class);
});

it('viola CHECK quando realizado=false sem motivo', function () {
    expect(fn () => criarItemBase(null, false))->toThrow(QueryException::class);
});

it('viola CHECK quando realizado=true com motivo', function () {
    $motivoId = DB::table('motivos_recusa')->insertGetId(['descricao' => 'TESTE']);

    expect(fn () => criarItemBase($motivoId, true))->toThrow(QueryException::class);
});

it('aceita item recusado com motivo', function () {
    $motivoId = DB::table('motivos_recusa')->insertGetId(['descricao' => 'TESTE']);
    criarItemBase($motivoId, false);

    expect(DB::table('itens_chamado')->count())->toBe(1);
});

it('dim_data possui 2557 linhas e contém 20240101', function () {
    expect(DB::table('dw.dim_data')->count())->toBe(2557)
        ->and(DB::table('dw.dim_data')->where('data_key', 20240101)->exists())->toBeTrue();
});

it('seeders rodam duas vezes sem erro', function () {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    expect(DB::table('catalogo_atividades')->count())->toBe(8)
        ->and(DB::table('motivos_recusa')->count())->toBe(3)
        ->and(User::count())->toBe(2);
});

it('catálogo de motivos não contém SEM MATRÍCULA', function () {
    $this->seed(DatabaseSeeder::class);

    $existe = DB::table('motivos_recusa')
        ->where('descricao_normalizada', DB::raw("public.normalizar_texto('SEM MATRÍCULA')"))
        ->exists();

    expect($existe)->toBeFalse();
});
