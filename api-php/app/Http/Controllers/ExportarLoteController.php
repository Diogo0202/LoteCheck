<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Infrastructure\Factories\ExportFactory;
use App\Infrastructure\Persistence\Eloquent\LoteChamadoModel;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ExportarLoteController extends Controller
{
    public function __invoke(string $codigo, ExportFactory $factory): StreamedResponse
    {
        Gate::authorize('exportar', LoteChamadoModel::class);
        $lote = LoteChamadoModel::query()->with('supervisor')->where('codigo_id_chamado', $codigo)->firstOrFail();
        $writer = $factory->criar($lote);
        $nome = 'lote-'.(Str::slug($lote->codigo_id_chamado) ?: $lote->id).'.xlsx';

        return response()->streamDownload(static fn () => $writer->save('php://output'), $nome, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
