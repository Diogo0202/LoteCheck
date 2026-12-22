<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class UserResource extends JsonResource
{
    public static $wrap = null;

    /** @return array{id: int, nome: string, email: string, papel: string} */
    public function toArray(Request $request): array
    {
        /** @var User $usuario */
        $usuario = $this->resource;

        return [
            'id' => $usuario->id,
            'nome' => $usuario->nome,
            'email' => $usuario->email,
            'papel' => $usuario->papel->value,
        ];
    }
}
