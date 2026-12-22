<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\UseCases\ObterHistoricoSupervisor;
use App\Http\Requests\HistoricoSupervisorRequest;
use Illuminate\Http\JsonResponse;

final class HistoricoSupervisorController extends Controller
{
    public function show(
        HistoricoSupervisorRequest $request,
        string $supervisorId,
        ObterHistoricoSupervisor $obterHistorico,
    ): JsonResponse {
        $id = filter_var($supervisorId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($id === false, 404);
        $historico = $obterHistorico->executar((int) $id, $request->dias());
        abort_if($historico === null, 404);

        return response()->json($historico);
    }
}
