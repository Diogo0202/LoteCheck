<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Application\Contracts\HistoricoItemQuery;
use App\Application\DTO\HistoricoItemEntrada;
use App\Domain\Exceptions\ItemNaoEncontradoException;
use App\Domain\Repositories\LoteRepository;

final readonly class ObterHistoricoItem
{
    public function __construct(
        private LoteRepository $lotes,
        private HistoricoItemQuery $historico,
    ) {}

    /** @return list<HistoricoItemEntrada> */
    public function executar(int $itemId): array
    {
        if ($this->lotes->buscarItem($itemId) === null) {
            throw new ItemNaoEncontradoException('Item não encontrado.');
        }

        return $this->historico->doItem($itemId);
    }
}
