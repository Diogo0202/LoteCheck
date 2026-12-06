<?php

declare(strict_types=1);

namespace App\Infrastructure\Outbox;

use App\Domain\Events\DomainEvent;
use DateTimeImmutable;

final readonly class RehydratedDomainEvent implements DomainEvent
{
    /**
     * @param array<string, mixed> $payload
     */
    public function __construct(
        private string $eventId,
        private string $eventType,
        private string $aggregateType,
        private string $aggregateId,
        private int $eventVersion,
        private int $authorId,
        private DateTimeImmutable $occurredAt,
        private array $payload,
    ) {
    }

    public function eventId(): string
    {
        return $this->eventId;
    }

    public function type(): string
    {
        return $this->eventType;
    }

    public function aggregateType(): string
    {
        return $this->aggregateType;
    }

    public function aggregateId(): string
    {
        return $this->aggregateId;
    }

    public function versao(): int
    {
        return $this->eventVersion;
    }

    public function autorId(): int
    {
        return $this->authorId;
    }

    public function occurredAt(): DateTimeImmutable
    {
        return $this->occurredAt;
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        return $this->payload;
    }
}
