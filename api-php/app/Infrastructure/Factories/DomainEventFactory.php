<?php

declare(strict_types=1);

namespace App\Infrastructure\Factories;

use App\Domain\Events\DomainEvent;
use App\Infrastructure\Outbox\RehydratedDomainEvent;
use App\Infrastructure\Persistence\Eloquent\OutboxEventModel;
use DateTimeImmutable;
use DateTimeInterface;
use InvalidArgumentException;
use Ramsey\Uuid\Uuid;

final class DomainEventFactory
{
    private const TIPOS_SUPORTADOS = ['LoteRegistrado', 'ItemRecusado', 'ItemReaberto'];

    public function fromOutboxRow(OutboxEventModel $row): DomainEvent
    {
        $payload = $row->getAttribute('payload');
        if (! is_array($payload) || array_is_list($payload)) {
            throw new InvalidArgumentException('Payload do evento precisa ser um objeto JSON.');
        }

        $eventId = (string) $row->getAttribute('id');
        if (! Uuid::isValid($eventId)) {
            throw new InvalidArgumentException('Identificador UUID inválido no evento.');
        }

        $type = (string) $row->getAttribute('type');
        if (! in_array($type, self::TIPOS_SUPORTADOS, true)) {
            throw new InvalidArgumentException("Tipo de evento sem projetor registrado: {$type}.");
        }

        $aggregateType = (string) $row->getAttribute('aggregate_type');
        $aggregateId = (string) $row->getAttribute('aggregate_id');
        $version = (int) ($payload['versao'] ?? 1);
        $authorId = (int) ($payload['autor_id'] ?? 0);

        if ($aggregateType === '' || $aggregateId === '' || $version < 1 || $authorId < 1) {
            throw new InvalidArgumentException('Metadados obrigatórios do evento estão inválidos.');
        }

        $aggregateEsperado = $type === 'LoteRegistrado' ? 'lote' : 'item';
        if ($aggregateType !== $aggregateEsperado) {
            throw new InvalidArgumentException('Tipo do agregado não corresponde ao tipo de evento.');
        }

        $occurredAt = $row->getAttribute('occurred_at');
        if ($occurredAt instanceof DateTimeInterface) {
            $occurredAt = DateTimeImmutable::createFromInterface($occurredAt);
        } else {
            $occurredAt = new DateTimeImmutable((string) $occurredAt);
        }

        return new RehydratedDomainEvent(
            $eventId,
            $type,
            $aggregateType,
            $aggregateId,
            $version,
            $authorId,
            $occurredAt,
            $payload,
        );
    }
}
