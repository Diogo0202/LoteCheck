<?php

declare(strict_types=1);

namespace App\Domain\Repositories;

use App\Domain\Lote\CodigoChamado;
use App\Domain\Lote\ItemChamado;
use App\Domain\Lote\LoteChamado;
use DateTimeImmutable;

interface LoteRepository
{
    public function existeCodigo(CodigoChamado $codigo): bool;

    /** Persiste e devolve o lote com ids. */
    public function salvar(LoteChamado $lote): LoteChamado;

    public function buscarPorCodigo(CodigoChamado $codigo): ?LoteChamado;

    public function buscarItem(int $itemId): ?ItemChamado;

    public function codigoDoLoteDoItem(int $itemId): ?string;

    /** UPDATE ... WHERE versao = :esperada; false indica conflito de versão. */
    public function atualizarItemSeVersao(ItemChamado $novo, int $versaoEsperada, int $autorId): bool;

    public function registrarHistorico(ItemChamado $anterior, ItemChamado $novo, int $autorId, DateTimeImmutable $em): void;
}
