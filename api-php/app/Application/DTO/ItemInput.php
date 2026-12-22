<?php

declare(strict_types=1);

namespace App\Application\DTO;

final readonly class ItemInput
{
    public function __construct(
        public ?int $linhaPlanilha,
        public string $matricula,
        public ?string $celula,
        public string $dataAtividade,
        public ?string $horaInicio,
        public ?string $horaFim,
        public ?int $atividadeId,
        public ?string $motivoAjuste,
    ) {}
}
