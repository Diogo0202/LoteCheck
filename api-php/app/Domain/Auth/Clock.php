<?php

declare(strict_types=1);

namespace App\Domain\Auth;

use DateTimeImmutable;

/**
 * Fonte de "agora" e "hoje" no fuso America/Sao_Paulo. Injetável para testes.
 */
interface Clock
{
    public const FUSO = 'America/Sao_Paulo';

    public function agora(): DateTimeImmutable;

    /** Data de hoje (00:00) em America/Sao_Paulo. */
    public function hoje(): DateTimeImmutable;
}
