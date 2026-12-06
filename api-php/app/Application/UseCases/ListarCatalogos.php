<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Domain\Repositories\CatalogoRepository;
use App\Infrastructure\Cache\CatalogoCache;

final readonly class ListarCatalogos
{
    public function __construct(
        private CatalogoRepository $catalogos,
        private CatalogoCache $cache,
    ) {}

    public function executar(): CatalogosDto
    {
        return new CatalogosDto(
            $this->cache->lembrar('atividades', fn (): array => $this->catalogos->atividades()),
            $this->cache->lembrar('motivos', fn (): array => $this->catalogos->motivos()),
            $this->cache->lembrar('supervisores', fn (): array => $this->catalogos->supervisores()),
        );
    }
}
