<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use stdClass;

final class ListagemLotesQuery
{
    private const POR_PAGINA = 20;

    /** @return array{data: list<array<string, mixed>>, meta: array{pagina: int, ultima_pagina: int, total: int}} */
    public function listar(): array
    {
        $matriculas = DB::table('itens_chamado as i')
            ->selectRaw('count(DISTINCT i.matricula_hmac)')
            ->whereColumn('i.lote_id', 'l.id');

        $lotes = DB::table('lotes_chamados as l')
            ->join('supervisores as s', 's.id', '=', 'l.supervisor_id')
            ->join('users as u', 'u.id', '=', 'l.criado_por')
            ->select(['l.id', 'l.codigo_id_chamado', 'l.nome_planilha', 'l.data_registro', 's.nome as supervisor', 'u.nome as autor'])
            ->selectSub($matriculas, 'total_matriculas')
            ->orderByDesc('l.data_registro')
            ->orderByDesc('l.id')
            ->paginate(self::POR_PAGINA);

        /** @var list<array<string, mixed>> $dados */
        $dados = [];
        foreach ($lotes->items() as $lote) {
            /** @var stdClass $lote */
            $dados[] = [
                'id' => (int) $lote->id,
                'codigo_id_chamado' => $lote->codigo_id_chamado,
                'data_registro' => (new DateTimeImmutable((string) $lote->data_registro))->format(DateTimeInterface::ATOM),
                'nome_planilha' => $lote->nome_planilha,
                'supervisor' => $lote->supervisor,
                'autor' => $lote->autor,
                'total_matriculas' => (int) $lote->total_matriculas,
            ];
        }

        return [
            'data' => $dados,
            'meta' => [
                'pagina' => $lotes->currentPage(),
                'ultima_pagina' => $lotes->lastPage(),
                'total' => $lotes->total(),
            ],
        ];
    }
}
