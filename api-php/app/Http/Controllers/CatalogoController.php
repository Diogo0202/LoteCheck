<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\UseCases\ListarCatalogos;
use App\Http\Resources\CatalogosResource;

final class CatalogoController extends Controller
{
    public function index(ListarCatalogos $listarCatalogos): CatalogosResource
    {
        return new CatalogosResource($listarCatalogos->executar());
    }
}
