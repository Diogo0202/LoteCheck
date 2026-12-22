<?php

declare(strict_types=1);

namespace App\Application\DTO;

final readonly class AlterarStatusInput
{
    public function __construct(
        public int $itemId,
        public bool $realizado,
        public ?int $motivoRecusaId,
        public ?string $observacao,
        public int $versaoEsperada,
        public int $autorId,
    ) {}
}
