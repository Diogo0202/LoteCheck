<?php

declare(strict_types=1);

use App\Infrastructure\Outbox\OutboxRelay;
use App\Infrastructure\Persistence\Eloquent\OutboxEventModel;
use Illuminate\Support\Facades\Artisan;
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
        ->and($falho->last_error)->not->toContain('TipoDesconhecido')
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

it('relata atividade do worker e atraso sem expor o conteúdo dos eventos', function (): void {
    $heartbeat = tempnam(sys_get_temp_dir(), 'lotecheck-outbox-test-');
    expect($heartbeat)->toBeString();
    $metrics = tempnam(sys_get_temp_dir(), 'lotecheck-metrics-test-');
    expect($metrics)->toBeString();
    config()->set('outbox.heartbeat_path', $heartbeat);
    config()->set('outbox.metrics_path', $metrics);

    try {
        expect(Artisan::call('outbox:status', ['--export' => true]))->toBe(0)
            ->and(json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['status'])->toBe('ok');
        expect(file_get_contents($metrics))
            ->toContain('lotecheck_outbox_database_available 1')
            ->toContain('lotecheck_outbox_pending 0');

        touch($heartbeat, time() - 120);
        OutboxEventModel::query()->create([
            'aggregate_type' => 'item',
            'aggregate_id' => '42',
            'type' => 'ItemReaberto',
            'payload' => ['autor_id' => 1],
            'occurred_at' => now()->subMinutes(6),
            'attempts' => 1,
            'last_error' => 'conteudo-reservado',
        ]);
        config()->set('outbox.backlog_max_events', 0);

        expect(Artisan::call('outbox:status', ['--export' => true]))->toBe(1);
        $saida = Artisan::output();
        $estado = json_decode($saida, true, flags: JSON_THROW_ON_ERROR);
        expect($estado['motivos'])->toBe(['worker_sem_atividade', 'projecoes_atrasadas', 'fila_acima_do_limite'])
            ->and($estado['pendentes'])->toBe(1)
            ->and($estado['com_falhas'])->toBe(1)
            ->and($estado['atraso_segundos'])->toBeGreaterThan(300)
            ->and($saida)->not->toContain('conteudo-reservado');
        expect(file_get_contents($metrics))
            ->toContain('lotecheck_outbox_pending 1')
            ->toContain('lotecheck_outbox_failed_pending 1')
            ->toContain('lotecheck_outbox_events 1')
            ->not->toContain('conteudo-reservado');

        OutboxEventModel::query()->update(['published_at' => now()]);
        touch($heartbeat);
        expect(Artisan::call('outbox:status', ['--export' => true]))->toBe(0);
        expect(file_get_contents($metrics))->toContain('lotecheck_outbox_pending 0');
    } finally {
        unlink($heartbeat);
        unlink($metrics);
    }
});
