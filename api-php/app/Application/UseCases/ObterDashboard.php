<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Infrastructure\Persistence\DashboardQuery;

final readonly class ObterDashboard
{
    public function __construct(private DashboardQuery $consulta) {}

    /** @return array<string, mixed> */
    public function executar(int $dias = 90): array
    {
        return $this->consulta->dashboard($dias);
    }
}
