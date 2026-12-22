<?php

declare(strict_types=1);

namespace App\Domain\Auth;

enum Papel: string
{
    case Analista = 'analista';
    case Gestor = 'gestor';

    public function podeAuditar(): bool
    {
        return $this === self::Analista;
    }
}
