<?php

declare(strict_types=1);

namespace App\Domain\Events;

final readonly class ItemReaberto extends EventoDeItem
{
    public function type(): string
    {
        return 'ItemReaberto';
    }
}
