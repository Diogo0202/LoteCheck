<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Application\Contracts\HistoricoItemQuery;
use App\Application\DTO\HistoricoItemEntrada;
use Illuminate\Support\Facades\DB;

final class EloquentHistoricoItemQuery implements HistoricoItemQuery
{
    public function doItem(int $itemId): array
    {
        $linhas = DB::table('item_status_historico as h')
            ->leftJoin('users as u', 'u.id', '=', 'h.autor_id')
            ->where('h.item_id', $itemId)
            ->orderBy('h.versao')
            ->get(['h.versao', 'h.realizado_anterior', 'h.realizado_novo', 'h.motivo_recusa_id', 'h.observacao', 'h.autor_id', 'u.nome as autor_nome', 'h.ocorrido_em']);

        $entradas = [];
        foreach ($linhas as $linha) {
            $entradas[] = new HistoricoItemEntrada(
                (int) $linha->versao,
                (bool) $linha->realizado_anterior,
                (bool) $linha->realizado_novo,
                $linha->motivo_recusa_id === null ? null : (int) $linha->motivo_recusa_id,
                $linha->observacao === null ? null : (string) $linha->observacao,
                (int) $linha->autor_id,
                $linha->autor_nome === null ? null : (string) $linha->autor_nome,
                new \DateTimeImmutable((string) $linha->ocorrido_em),
            );
        }

        return $entradas;
    }
}
