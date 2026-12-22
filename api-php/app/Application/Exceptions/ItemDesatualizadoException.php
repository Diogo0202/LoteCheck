<?php

declare(strict_types=1);

namespace App\Application\Exceptions;

use App\Domain\Exceptions\VersaoDesatualizadaException;

/** Conflito otimista de versão, carregando a versão vigente para o cliente. */
final class ItemDesatualizadoException extends VersaoDesatualizadaException
{
    public function __construct(public readonly int $versaoAtual)
    {
        parent::__construct('Item alterado por outra pessoa');
    }
}
