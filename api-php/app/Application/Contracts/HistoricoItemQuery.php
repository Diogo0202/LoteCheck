<?php

declare(strict_types=1);

namespace App\Application\Contracts;

use App\Application\DTO\HistoricoItemEntrada;

/** Leitura do histórico de auditoria de um item (lado de consulta; o domínio só grava). */
interface HistoricoItemQuery
{
    /** @return list<HistoricoItemEntrada> da mais antiga para a mais recente */
    public function doItem(int $itemId): array;
}
