<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

final class ItemPolicy
{
    /** Somente o analista recusa/reabre itens; o gestor apenas lê. */
    public function alterarStatus(User $user): bool
    {
        return $user->papel->podeAuditar();
    }
}
