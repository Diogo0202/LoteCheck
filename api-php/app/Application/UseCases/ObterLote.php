<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Domain\Exceptions\ItemNaoEncontradoException;
use App\Domain\Lote\CodigoChamado;
use App\Domain\Lote\LoteChamado;
use App\Domain\Repositories\LoteRepository;

final readonly class ObterLote
{
    public function __construct(private LoteRepository $lotes) {}

    public function executar(string $codigo): LoteChamado
    {
        return $this->lotes->buscarPorCodigo(CodigoChamado::de($codigo))
            ?? throw new ItemNaoEncontradoException('Lote não encontrado.');
    }
}
