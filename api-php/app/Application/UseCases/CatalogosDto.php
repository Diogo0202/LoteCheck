<?php

declare(strict_types=1);

namespace App\Application\UseCases;

/** DTO de saída: id => texto de cada catálogo. */
final readonly class CatalogosDto
{
    /**
     * @param  array<int, string>  $atividades
     * @param  array<int, string>  $motivosRecusa
     * @param  array<int, string>  $supervisores
     */
    public function __construct(
        public array $atividades,
        public array $motivosRecusa,
        public array $supervisores,
    ) {}
}
