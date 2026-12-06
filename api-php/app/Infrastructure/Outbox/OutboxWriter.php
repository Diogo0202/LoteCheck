<?php

declare(strict_types=1);

namespace App\Infrastructure\Outbox;

use App\Domain\Events\DomainEvent;
use App\Domain\Repositories\EventPublisher;
use App\Infrastructure\Persistence\Eloquent\OutboxEventModel;
use DateTimeInterface;

/** Grava eventos em outbox_events; deve ser chamado dentro da mesma transação do OLTP. */
final class OutboxWriter implements EventPublisher
{
    public function publicar(DomainEvent ...$eventos): void
    {
        foreach ($eventos as $evento) {
            OutboxEventModel::query()->create([
                'id' => $evento->eventId(),
                'aggregate_type' => $evento->aggregateType(),
                'aggregate_id' => $evento->aggregateId(),
                'type' => $evento->type(),
                'payload' => $evento->payload(),
                'occurred_at' => $evento->occurredAt()->format(DateTimeInterface::ATOM),
            ]);
        }
    }
}
