<?php

declare(strict_types=1);

namespace App\Application\Contracts;

use App\Application\DTO\RegistrarLoteInput;
use App\Domain\Lote\LoteChamado;
use DateTimeImmutable;

interface FabricaDeLote
{
    public function fromInput(RegistrarLoteInput $input, int $autorId, DateTimeImmutable $agora): LoteChamado;
}
