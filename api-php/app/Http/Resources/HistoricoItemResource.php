<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Application\DTO\HistoricoItemEntrada;
use DateTimeInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class HistoricoItemResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var HistoricoItemEntrada $entrada */
        $entrada = $this->resource;

        return [
            'versao' => $entrada->versao,
            'realizado_anterior' => $entrada->realizadoAnterior,
            'realizado_novo' => $entrada->realizadoNovo,
            'motivo_recusa_id' => $entrada->motivoRecusaId,
            'observacao' => $entrada->observacao,
            'autor_id' => $entrada->autorId,
            'autor_nome' => $entrada->autorNome,
            'ocorrido_em' => $entrada->ocorridoEm->format(DateTimeInterface::ATOM),
        ];
    }
}
