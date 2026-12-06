<?php

declare(strict_types=1);

namespace App\Infrastructure\Cache;

use Closure;
use Illuminate\Contracts\Cache\Repository;

/**
 * Cache de leitura dos catálogos. Registrado como singleton no container
 * (ver CatalogoServiceProvider).
 */
final class CatalogoCache
{
    private const PREFIXO = 'catalogo:';

    private const CHAVES = ['atividades', 'motivos', 'supervisores'];

    public function __construct(
        private readonly Repository $cache,
        private readonly int $ttlSegundos = 3600,
    ) {}

    /**
     * @param  Closure(): array<int, string>  $carregar
     * @return array<int, string>
     */
    public function lembrar(string $chave, Closure $carregar): array
    {
        /** @var array<int, string> */
        return $this->cache->remember(self::PREFIXO.$chave, $this->ttlSegundos, $carregar);
    }

    public function invalidar(): void
    {
        foreach (self::CHAVES as $chave) {
            $this->cache->forget(self::PREFIXO.$chave);
        }
    }
}
