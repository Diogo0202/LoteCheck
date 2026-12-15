<?php

declare(strict_types=1);

namespace App\Domain\Lote;

enum StatusItem: string
{
    case Realizado = 'realizado';
    case Recusado = 'recusado';
}
