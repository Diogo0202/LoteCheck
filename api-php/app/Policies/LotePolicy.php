<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

final class LotePolicy
{
    /** Somente o analista importa lotes. */
    public function create(User $user): bool
    {
        return $user->papel->podeAuditar();
    }

    /**
     * Leitura/exportação liberada a qualquer usuário autenticado (analista e gestor).
     *
     * Decisão (SEC-05): o escopo de acesso é global. Analista e gestor consultam todos os
     * supervisores (lotes, painel, histórico e XLSX) até a matriz de acesso de produção ficar
     * pronta. Se o escopo for restringido, atualize esta política e o teste
     * tests/Feature/Acesso/EscopoSupervisoresTest.php.
     */
    public function exportar(User $user): bool
    {
        return true;
    }
}
