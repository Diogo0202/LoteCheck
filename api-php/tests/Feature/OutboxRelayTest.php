<?php

declare(strict_types=1);

use App\Infrastructure\Outbox\OutboxRelay;
use App\Infrastructure\Persistence\Eloquent\OutboxEventModel;
use Illuminate\Support\Facades\Log;

it('continua para o próximo evento quando uma mensagem falha', function (): void {
    $horario = now()->subMinute();
    OutboxEventModel::query()->create([
        'id' => 'a158cb6e-a5c2-4c3e-93cc-fffd3135d167',
        'aggregate_type' => 'item',
        'aggregate_id' => '41',
        'type' => 'TipoDesconhecido',
        'payload' => ['autor_id' => 3],
        'occurred_at' => $horario,
    ]);
    OutboxEventModel::query()->create([
        'id' => 'a158cb6e-a5c2-4c3e-93cc-fffd3135d168',
        'aggregate_type' => 'item',
        'aggregate_id' => '42',
        'type' => 'ItemReaberto',
        'payload' => ['item_id' => 42, 'versao' => 3, 'realizado' => true, 'autor_id' => 4],
        'occurred_at' => $horario->addSecond(),
    ]);

    Log::spy();

    expect(app(OutboxRelay::class)->processarPendentes())->toBe(1);

    $falho = OutboxEventModel::query()->findOrFail('a158cb6e-a5c2-4c3e-93cc-fffd3135d167');
    $sucesso = OutboxEventModel::query()->findOrFail('a158cb6e-a5c2-4c3e-93cc-fffd3135d168');
    expect($falho->published_at)->toBeNull()
        ->and($falho->attempts)->toBe(1)
        ->and($falho->last_error)->toContain('retry-after:')
        ->and($sucesso->published_at)->not->toBeNull()
        ->and($sucesso->attempts)->toBe(1)
        ->and($sucesso->last_error)->toBeNull();
    $this->assertDatabaseHas('dw.processed_events', [
        'event_id' => 'a158cb6e-a5c2-4c3e-93cc-fffd3135d168',
    ]);

    expect(app(OutboxRelay::class)->processarPendentes())->toBe(0)
        ->and($falho->refresh()->attempts)->toBe(1);

    Log::shouldHaveReceived('warning')->once();
});

it('impõe limite máximo de cem eventos por leva', function (): void {
    expect(fn () => app(OutboxRelay::class)->processarPendentes(101))
        ->toThrow(InvalidArgumentException::class);
});
