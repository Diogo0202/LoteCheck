<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Lote\CodigoChamado;
use App\Infrastructure\Factories\ExportFactory;
use App\Infrastructure\Persistence\Eloquent\LoteChamadoModel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ExportarLoteController extends Controller
{
    public function __invoke(Request $request, ExportFactory $factory, ?string $codigo = null): StreamedResponse
    {
        Gate::authorize('exportar', LoteChamadoModel::class);
        if ($codigo === null) {
            /** @var array{codigo: string} $dados */
            $dados = $request->validate(['codigo' => ['required', 'string', 'max:60']]);
            $codigo = $dados['codigo'];
        }

        $lote = LoteChamadoModel::buscarPorCodigo(CodigoChamado::de($codigo));
        abort_if($lote === null, 404);
        $lote->load('supervisor');
        $writer = $factory->criar($lote);
        $nome = 'lote-'.(Str::slug($lote->codigo_id_chamado) ?: $lote->id).'.xlsx';

        return response()->streamDownload(static fn () => $writer->save('php://output'), $nome, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
