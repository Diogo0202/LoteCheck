<?php

declare(strict_types=1);

namespace App\Domain\Lote;

use App\Domain\Exceptions\ValorInvalidoException;
use DateTimeImmutable;

final readonly class LoteChamado
{
    /**
     * @param list<ItemChamado> $itens
     */
    public function __construct(
        public ?int $id,
        public CodigoChamado $codigo,
        public int $supervisorId,
        public DateTimeImmutable $dataRegistro,
        public int $criadoPor,
        public array $itens,
    ) {
        if ($itens === []) {
            throw new ValorInvalidoException('O lote precisa ter ao menos um item.');
        }
    }

    /**
     * @param list<ItemChamado> $itens
     */
    public static function reconstituir(
        int $id,
        CodigoChamado $codigo,
        int $supervisorId,
        DateTimeImmutable $dataRegistro,
        int $criadoPor,
        array $itens,
    ): self {
        return new self($id, $codigo, $supervisorId, $dataRegistro, $criadoPor, $itens);
    }

    /**
     * @param list<int> $itemIds ids na mesma ordem dos itens
     */
    public function comIds(int $loteId, array $itemIds): self
    {
        if (count($itemIds) !== count($this->itens)) {
            throw new ValorInvalidoException('Quantidade de ids difere da quantidade de itens.');
        }

        $itens = [];
        foreach ($this->itens as $i => $item) {
            $itens[] = $item->comId($itemIds[$i]);
        }

        return new self($loteId, $this->codigo, $this->supervisorId, $this->dataRegistro, $this->criadoPor, $itens);
    }
}