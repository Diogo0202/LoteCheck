<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\UseCases\ObterHistoricoItem;
use App\Http\Resources\HistoricoItemResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class ItemHistoricoController extends Controller
{
    public function index(int $id, ObterHistoricoItem $obter): AnonymousResourceCollection
    {
        return HistoricoItemResource::collection($obter->executar($id));
    }
}
