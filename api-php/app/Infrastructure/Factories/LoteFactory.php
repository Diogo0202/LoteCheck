<?php

declare(strict_types=1);

namespace App\Infrastructure\Factories;

use App\Application\Contracts\FabricaDeLote;
use App\Application\DTO\RegistrarLoteInput;
use App\Domain\Exceptions\ValorInvalidoException;
use App\Domain\Lote\CodigoChamado;
use App\Domain\Lote\Intervalo;
use App\Domain\Lote\ItemChamado;
use App\Domain\Lote\LoteChamado;
use DateTimeImmutable;

/** Factory Method: monta o agregado LoteChamado (itens realizado=true, versao=1) a partir do DTO. */
final class LoteFactory implements FabricaDeLote
{
    public function fromInput(RegistrarLoteInput $input, int $autorId, DateTimeImmutable $agora): LoteChamado
    {
        if (! is_int($input->supervisor)) {
            throw new ValorInvalidoException('O supervisor deve estar cadastrado antes de montar o chamado.');
        }
        $itens = [];
        foreach ($input->itens as $item) {
            $itens[] = ItemChamado::novo(
                $item->linhaPlanilha,
                $item->matricula,
                $item->celula,
                new DateTimeImmutable($item->dataAtividade),
                $item->horaInicio !== null && $item->horaFim !== null ? Intervalo::de($item->horaInicio, $item->horaFim) : null,
                $item->atividadeId,
                $item->motivoAjuste,
            );
        }

        return new LoteChamado(null, CodigoChamado::de($input->codigo), $input->supervisor, $agora, $autorId, $itens, $input->nomePlanilha);
    }
}
