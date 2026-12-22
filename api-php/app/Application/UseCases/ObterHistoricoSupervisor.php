<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Infrastructure\Persistence\DashboardQuery;

final readonly class ObterHistoricoSupervisor
{
    public function __construct(private DashboardQuery $consulta) {}

    /** @return array<string, mixed>|null */
    public function executar(int $supervisorId, int $dias = 90): ?array
    {
        return $this->consulta->historicoSupervisor($supervisorId, $dias);
    }
}
