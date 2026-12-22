<?php

declare(strict_types=1);

namespace App\Application\DTO;

use DateTimeImmutable;

final readonly class HistoricoItemEntrada
{
    public function __construct(
        public int $versao,
        public bool $realizadoAnterior,
        public bool $realizadoNovo,
        public ?int $motivoRecusaId,
        public ?string $observacao,
        public int $autorId,
        public ?string $autorNome,
        public DateTimeImmutable $ocorridoEm,
    ) {}
}
