<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Lote\LoteChamado;
use DateTimeInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class LoteResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var LoteChamado $lote */
        $lote = $this->resource;

        return [
            'id' => $lote->id,
            'codigo_id_chamado' => $lote->codigo->valor(),
            'supervisor_id' => $lote->supervisorId,
            'data_registro' => $lote->dataRegistro->format(DateTimeInterface::ATOM),
            'criado_por' => $lote->criadoPor,
            'nome_planilha' => $lote->nomePlanilha,
            'total_matriculas' => $lote->totalMatriculas(),
            'total_itens' => count($lote->itens),
            'itens' => ItemChamadoResource::collection($lote->itens),
        ];
    }
}
