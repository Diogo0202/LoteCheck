<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\UseCases\ObterDashboard;
use App\Http\Requests\DashboardRequest;
use Illuminate\Http\JsonResponse;

final class DashboardController extends Controller
{
    public function index(DashboardRequest $request, ObterDashboard $obterDashboard): JsonResponse
    {
        return response()->json($obterDashboard->executar($request->dias()));
    }
}
