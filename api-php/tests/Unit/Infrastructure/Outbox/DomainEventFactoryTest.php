<?php

declare(strict_types=1);

use App\Domain\Events\DomainEvent;
use App\Infrastructure\Factories\DomainEventFactory;
use App\Infrastructure\Outbox\RehydratedDomainEvent;
use App\Infrastructure\Persistence\Eloquent\OutboxEventModel;
use Tests\TestCase;

uses(TestCase::class);

it('rehidrata evento do outbox sem perder metadados ou payload', function (): void {
    $row = new OutboxEventModel([
        'id' => 'a158cb6e-a5c2-4c3e-93cc-fffd3135d164',
        'aggregate_type' => 'item',
        'aggregate_id' => '42',
        'type' => 'ItemRecusado',
        'payload' => ['item_id' => 42, 'versao' => 2, 'realizado' => false, 'autor_id' => 7],
        'occurred_at' => '2026-12-06T03:20:00+00:00',
    ]);

    $event = (new DomainEventFactory)->fromOutboxRow($row);

    expect($event)
        ->toBeInstanceOf(DomainEvent::class)
        ->and($event->eventId())->toBe('a158cb6e-a5c2-4c3e-93cc-fffd3135d164')
        ->and($event->type())->toBe('ItemRecusado')
        ->and($event->aggregateId())->toBe('42')
        ->and($event->versao())->toBe(2)
        ->and($event->autorId())->toBe(7)
        ->and($event->payload()['realizado'])->toBeFalse();
});

it('usa versão um no evento de lote registrado', function (): void {
    $row = new OutboxEventModel([
        'id' => 'a158cb6e-a5c2-4c3e-93cc-fffd3135d165',
        'aggregate_type' => 'lote',
        'aggregate_id' => '8',
        'type' => 'LoteRegistrado',
        'payload' => ['autor_id' => 9, 'itens' => []],
        'occurred_at' => '2026-12-06T03:20:00+00:00',
    ]);

    $event = (new DomainEventFactory)->fromOutboxRow($row);

    expect($event)->toBeInstanceOf(RehydratedDomainEvent::class)
        ->and($event->versao())->toBe(1)
        ->and($event->autorId())->toBe(9);
});

it('rejeita tipo de evento sem projeção', function (): void {
    $row = new OutboxEventModel([
        'id' => 'a158cb6e-a5c2-4c3e-93cc-fffd3135d166',
        'aggregate_type' => 'item',
        'aggregate_id' => '42',
        'type' => 'EventoDesconhecido',
        'payload' => ['autor_id' => 9],
        'occurred_at' => '2026-12-06T03:20:00+00:00',
    ]);

    expect(fn () => (new DomainEventFactory)->fromOutboxRow($row))
        ->toThrow(InvalidArgumentException::class);
});
