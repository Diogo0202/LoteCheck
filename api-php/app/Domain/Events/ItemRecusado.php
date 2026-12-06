<?php

declare(strict_types=1);

namespace App\Domain\Events;

final readonly class ItemRecusado extends EventoDeItem
{
    public function type(): string
    {
        return 'ItemRecusado';
    }
}
