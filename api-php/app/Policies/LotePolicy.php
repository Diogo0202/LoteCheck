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

    /** Leitura/exportação liberada a qualquer usuário autenticado (analista e gestor). */
    public function exportar(User $user): bool
    {
        return true;
    }
}
