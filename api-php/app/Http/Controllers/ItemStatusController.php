<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\UseCases\AlterarStatusItem;
use App\Http\Requests\AlterarStatusRequest;
use App\Http\Resources\ItemChamadoResource;
use Illuminate\Support\Facades\Auth;

final class ItemStatusController extends Controller
{
    public function update(AlterarStatusRequest $request, int $id, AlterarStatusItem $alterar): ItemChamadoResource
    {
        $item = $alterar->executar($request->paraInput($id, (int) Auth::id()));

        return new ItemChamadoResource($item);
    }
}
