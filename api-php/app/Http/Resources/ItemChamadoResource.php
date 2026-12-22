<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Lote\ItemChamado;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class ItemChamadoResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var ItemChamado $item */
        $item = $this->resource;

        return [
            'id' => $item->id,
            'linha_planilha' => $item->linhaPlanilha,
            'matricula' => $item->matricula,
            'celula' => $item->celula,
            'data_atividade' => $item->dataAtividade->format('Y-m-d'),
            'hora_inicio' => $item->intervalo?->inicio(),
            'hora_fim' => $item->intervalo?->fim(),
            'atividade_id' => $item->atividadeId,
            'motivo_ajuste' => $item->motivoAjuste,
            'realizado' => $item->realizado,
            'motivo_recusa_id' => $item->motivoRecusaId,
            'observacao' => $item->observacao,
            'versao' => $item->versao,
            'duracao_min' => $item->intervalo?->duracaoMinutos(),
            'flag_menor_5min' => $item->intervalo?->menorQueCincoMinutos() ?? false,
        ];
    }
}
