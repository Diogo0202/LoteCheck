<?php

declare(strict_types=1);

use App\Infrastructure\Protecao\CifraDeCampo;
use App\Models\User;
use Illuminate\Support\Facades\DB;

it('cifra os dados em texto claro, reescreve o outbox e preserva as contagens', function (): void {
    $migration = require database_path('migrations/2026_12_14_000007_cifrar_matricula.php');
    $cifra = app(CifraDeCampo::class);
    $migration->down();

    $agora = now();
    $autor = User::factory()->create();
    $supervisorId = DB::table('supervisores')->insertGetId(['nome' => 'Ana', 'created_at' => $agora, 'updated_at' => $agora]);
    $atividadeId = DB::table('catalogo_atividades')->insertGetId(['nome' => 'Pausa', 'created_at' => $agora, 'updated_at' => $agora]);
    $loteId = DB::table('lotes_chamados')->insertGetId([
        'codigo_id_chamado' => 'CH-LEGADO', 'supervisor_id' => $supervisorId,
        'data_registro' => '2026-12-06 12:00:00+00', 'criado_por' => $autor->id,
    ]);
    foreach (['LEG-1', 'LEG-1', 'LEG-2'] as $matricula) {
        DB::table('itens_chamado')->insert([
            'lote_id' => $loteId, 'matricula' => $matricula, 'data_atividade' => '2026-12-04', 'atividade_id' => $atividadeId,
        ]);
    }
    DB::table('dw.dim_colaborador')->insert([['matricula' => 'LEG-1', 'celula' => 'A'], ['matricula' => 'LEG-2', 'celula' => null]]);
    DB::table('outbox_events')->insert([
        'id' => 'c158cb6e-a5c2-4c3e-93cc-fffd3135d101', 'aggregate_type' => 'lote', 'aggregate_id' => '1',
        'type' => 'LoteRegistrado', 'occurred_at' => $agora,
        'payload' => json_encode(['lote_id' => 1, 'itens' => [['item_id' => 1, 'matricula' => 'LEG-1'], ['item_id' => 2, 'matricula' => 'LEG-2']]]),
    ]);

    $migration->up();
    $migration->up();

    foreach (['itens_chamado', 'dw.dim_colaborador'] as $tabela) {
        foreach (DB::table($tabela)->pluck('matricula') as $valor) {
            expect($valor)->not->toContain('LEG-')
                ->and($cifra->temFormatoCifrado($valor))->toBeTrue();
        }
    }
    expect(DB::table('itens_chamado')->distinct()->count('matricula_hmac'))->toBe(2)
        ->and(DB::table('dw.dim_colaborador')->count())->toBe(2)
        ->and(DB::table('dw.dim_colaborador')->where('matricula_hmac', $cifra->indice('LEG-1'))->value('celula'))->toBe('A')
        ->and(DB::table('outbox_events')->whereRaw('payload::text LIKE ?', ['%LEG-%'])->exists())->toBeFalse();

    $itens = json_decode((string) DB::table('outbox_events')->value('payload'), true)['itens'];
    expect($cifra->decifrar($itens[0]['matricula_cifrada']))->toBe('LEG-1')
        ->and($itens[1]['matricula_hmac'])->toBe($cifra->indice('LEG-2'));

    $this->actingAs($autor, 'sanctum')->getJson('/api/me')->assertOk()->assertJsonPath('total_matriculas', 2);

    $migration->down();
    expect(DB::table('itens_chamado')->orderBy('id')->pluck('matricula')->all())->toBe(['LEG-1', 'LEG-1', 'LEG-2'])
        ->and(DB::table('dw.dim_colaborador')->orderBy('colaborador_key')->pluck('matricula')->all())->toBe(['LEG-1', 'LEG-2'])
        ->and(DB::table('outbox_events')->whereRaw('payload::text LIKE ?', ['%LEG-1%'])->exists())->toBeTrue();
    $migration->up();
});
