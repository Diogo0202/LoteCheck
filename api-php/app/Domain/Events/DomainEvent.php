<?php

declare(strict_types=1);

namespace App\Domain\Events;

use DateTimeImmutable;

interface DomainEvent
{
    public function eventId(): string;

    public function type(): string;

    public function aggregateType(): string;

    public function aggregateId(): string;

    public function versao(): int;

    public function autorId(): int;

    public function occurredAt(): DateTimeImmutable;

    /** @return array<string,mixed> */
    public function payload(): array;
}
