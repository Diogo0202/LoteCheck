<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Repositories\CatalogoRepository;
use App\Infrastructure\Cache\CatalogoCache;
use App\Infrastructure\Persistence\PgCatalogoRepository;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\ServiceProvider;

/** Frente D: bindings de catálogos (CatalogoRepository, CatalogoCache singleton). */
final class CatalogoServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(CatalogoRepository::class, PgCatalogoRepository::class);

        $this->app->singleton(
            CatalogoCache::class,
            fn ($app): CatalogoCache => new CatalogoCache($app->make(Repository::class)),
        );
    }

    public function boot(): void {}
}
