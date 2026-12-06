<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\UseCases\ObterLote;
use App\Application\UseCases\RegistrarLote;
use App\Http\Requests\StoreLoteRequest;
use App\Http\Resources\LoteResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

final class LoteController extends Controller
{
    public function store(StoreLoteRequest $request, RegistrarLote $registrar): JsonResponse
    {
        $lote = $registrar->executar($request->paraInput(), (int) Auth::id());

        return (new LoteResource($lote))->response()->setStatusCode(201);
    }

    public function show(string $codigo, ObterLote $obter): LoteResource
    {
        return new LoteResource($obter->executar($codigo));
    }
}
