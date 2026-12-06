<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Application\UseCases\CatalogosDto;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class CatalogosResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array{
     *     atividades: list<array{id: int, nome: string}>,
     *     motivos_recusa: list<array{id: int, descricao: string}>,
     *     supervisores: list<array{id: int, nome: string}>
     * }
     */
    public function toArray(Request $request): array
    {
        /** @var CatalogosDto $catalogos */
        $catalogos = $this->resource;

        $comNome = static function (array $itens): array {
            $saida = [];
            foreach ($itens as $id => $nome) {
                $saida[] = ['id' => $id, 'nome' => $nome];
            }

            return $saida;
        };

        $motivos = [];
        foreach ($catalogos->motivosRecusa as $id => $descricao) {
            $motivos[] = ['id' => $id, 'descricao' => $descricao];
        }

        return [
            'atividades' => $comNome($catalogos->atividades),
            'motivos_recusa' => $motivos,
            'supervisores' => $comNome($catalogos->supervisores),
        ];
    }
}
