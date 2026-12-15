<?php

declare(strict_types=1);

namespace App\Infrastructure\Protecao;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * Cast da matrícula: lê decifrado e grava cifrado junto do índice HMAC (coluna matricula_hmac).
 *
 * @implements CastsAttributes<string, string>
 */
final class MatriculaCifrada implements CastsAttributes
{
    /** @param  array<string, mixed>  $attributes */
    public function get(Model $model, string $key, mixed $value, array $attributes): string
    {
        return $value === null ? '' : app(CifraDeCampo::class)->decifrar((string) $value);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, string|null>
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): array
    {
        if ($value === null) {
            return [$key => null, 'matricula_hmac' => null];
        }

        $cifra = app(CifraDeCampo::class);

        return [
            $key => $cifra->cifrar((string) $value),
            'matricula_hmac' => $cifra->indice((string) $value),
        ];
    }
}
