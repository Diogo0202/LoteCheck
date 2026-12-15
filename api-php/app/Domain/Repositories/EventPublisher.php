<?php

declare(strict_types=1);

namespace App\Domain\Repositories;

use App\Domain\Events\DomainEvent;

/** Porta do outbox transacional. */
interface EventPublisher
{
    public function publicar(DomainEvent ...$eventos): void;
}
