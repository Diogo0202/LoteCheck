<?php

declare(strict_types=1);

namespace App\Application\Contracts;

/** Porta de transação: mantém os casos de uso livres de Laravel. */
interface TransactionManager
{
    /**
     * Executa a operação atomicamente; qualquer exceção desfaz tudo.
     *
     * @template T
     *
     * @param  callable(): T  $operacao
     * @return T
     */
    public function executar(callable $operacao): mixed;
}
