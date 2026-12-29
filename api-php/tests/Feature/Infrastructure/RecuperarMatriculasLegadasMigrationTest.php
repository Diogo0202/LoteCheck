<?php

declare(strict_types=1);

use App\Domain\Auth\Clock;
use App\Infrastructure\Outbox\OutboxRelay;
use App\Infrastructure\Protecao\CifraDeCampo;
use App\Models\User;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../Lotes/LoteTestSupport.php';

it('recupera matrículas de lotes pendentes e já projetados sem contar itens sem origem', function (): void {
    $agora = new DateTimeImmutable('2026-12-06T11:00:00-03:00');
    $clock = Mockery::mock(Clock::class);
    $clock->shouldReceive('agora')->andReturn($agora);
    $clock->shouldReceive('hoje')->andReturn($agora->setTime(0, 0));
    $this->app->instance(Clock::class, $clock);
    $this->actingAs(User::factory()->analista()->create(), 'sanctum');
    $catalogo = semearCatalogo($this);

    $registrarEventoLegado = function (string $codigo, bool $incluirItemSemOrigem = false) use ($catalogo): string {
        $payload = payloadLote($catalogo, $codigo, 3);
        $payload['itens'][1]['matricula'] = $payload['itens'][0]['matricula'];
        $loteId = $this->postJson('/api/lotes', $payload)->assertCreated()->json('data.id');

        $evento = DB::table('outbox_events')->where('aggregate_id', (string) $loteId)->first();
        $legado = json_decode($evento->payload, true, flags: JSON_THROW_ON_ERROR);
        foreach ($legado['itens'] as &$item) {
            unset($item['matricula_cifrada'], $item['matricula_hmac'], $item['celula'], $item['motivo_ajuste']);
        }
        unset($item);

        if ($incluirItemSemOrigem) {
            $legado['itens'][] = array_replace($legado['itens'][0], ['item_id' => 9000000]);
        }

        DB::table('outbox_events')->where('id', $evento->id)->update([
            'payload' => json_encode($legado, JSON_THROW_ON_ERROR),
        ]);

        return $evento->id;
    };

    $publicado = $registrarEventoLegado('tkt-000009021', true);
    $relay = app(OutboxRelay::class);
    expect($relay->processarPendentes())->toBe(1);
    $legadoPublicado = json_decode(
        DB::table('outbox_events')->where('id', $publicado)->value('payload'),
        true,
        flags: JSON_THROW_ON_ERROR,
    );
    $legadoPublicado['itens'][array_key_last($legadoPublicado['itens'])]['matricula'] = '999999';
    DB::table('outbox_events')->where('id', $publicado)->update([
        'payload' => json_encode($legadoPublicado, JSON_THROW_ON_ERROR),
    ]);
    $pendente = $registrarEventoLegado('tkt-000009022');
    $lotePendenteId = DB::table('outbox_events')->where('id', $pendente)->value('aggregate_id');
    $itemCruzadoId = DB::table('itens_chamado')->where('lote_id', $lotePendenteId)->orderBy('id')->value('id');
    $legadoPublicado['itens'][array_key_last($legadoPublicado['itens'])]['item_id'] = $itemCruzadoId;
    DB::table('outbox_events')->where('id', $publicado)->update([
        'payload' => json_encode($legadoPublicado, JSON_THROW_ON_ERROR),
    ]);
    DB::table('dw.fato_item_chamado')->where('item_id', 9000000)->update(['item_id' => $itemCruzadoId]);
    $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('solicitacoes.total_matriculas', 0);

    $migracao = require database_path('migrations/2026_12_14_000009_recuperar_matriculas_de_eventos_legados.php');
    $migracao->up();
    $migracao->up();

    $cifra = app(CifraDeCampo::class);
    $itensPublicados = json_decode(
        DB::table('outbox_events')->where('id', $publicado)->value('payload'),
        true,
        flags: JSON_THROW_ON_ERROR,
    )['itens'];
    $itensPendentes = json_decode(
        DB::table('outbox_events')->where('id', $pendente)->value('payload'),
        true,
        flags: JSON_THROW_ON_ERROR,
    )['itens'];
    expect(array_map(fn (array $item): string => $cifra->decifrar($item['matricula_cifrada']), $itensPendentes))
        ->toBe(['101', '101', '103'])
        ->and(array_column($itensPendentes, 'matricula'))->toBe([])
        ->and(array_column($itensPublicados, 'matricula'))->toBe([])
        ->and(DB::table('outbox_events')->where('id', $publicado)->value('published_at'))->not->toBeNull()
        ->and(DB::table('dw.fato_item_chamado')->where('item_id', $itemCruzadoId)->value('colaborador_key'))->toBeNull();
    $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('solicitacoes.total_matriculas', 2);

    expect($relay->processarPendentes())->toBe(1)
        ->and(DB::table('dw.fato_item_chamado')->where('item_id', $itemCruzadoId)->value('colaborador_key'))->not->toBeNull()
        ->and(DB::table('dw.fato_item_chamado')->where('item_id', $itemCruzadoId)->value('lote_codigo'))->toBe('tkt-000009022');
    $this->getJson('/api/dashboard')->assertOk()
        ->assertJsonPath('solicitacoes.total_matriculas', 4)
        ->assertJsonPath('solicitacoes.dia_recorde.total_matriculas', 4)
        ->assertJsonPath('solicitacoes.supervisores.0.total_matriculas', 4);
});
