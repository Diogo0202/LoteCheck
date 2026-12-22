<?php

declare(strict_types=1);

namespace App\Application\DTO;

final readonly class RegistrarLoteInput
{
    /**
     * @param  list<ItemInput>  $itens
     */
    public function __construct(
        public string $codigo,
        public int|string $supervisor,
        public array $itens,
        public ?string $nomePlanilha = null,
    ) {}
}
