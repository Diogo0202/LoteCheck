<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\UseCases\ObterLote;
use App\Application\UseCases\RegistrarLote;
use App\Http\Requests\StoreLoteRequest;
use App\Http\Resources\LoteResource;
use App\Infrastructure\Persistence\ListagemLotesQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final class LoteController extends Controller
{
    public function index(ListagemLotesQuery $listagem): JsonResponse
    {
        return response()->json($listagem->listar());
    }

    public function store(StoreLoteRequest $request, RegistrarLote $registrar): JsonResponse
    {
        $lote = $registrar->executar($request->paraInput(), (int) Auth::id());

        return (new LoteResource($lote))->response()->setStatusCode(201);
    }

    public function show(Request $request, ObterLote $obter, ?string $codigo = null): LoteResource
    {
        if ($codigo === null) {
            /** @var array{codigo: string} $dados */
            $dados = $request->validate(['codigo' => ['required', 'string', 'max:60']]);
            $codigo = $dados['codigo'];
        }

        return new LoteResource($obter->executar($codigo));
    }
}
