<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

/**
 * Lê TRUSTED_PROXIES (lista separada por vírgulas, ou "*"). Vazio significa não confiar em proxy algum.
 *
 * @return array<int, string>|string|null
 */
$proxiesConfiaveis = static function (): array|string|null {
    $valor = trim((string) env('TRUSTED_PROXIES', ''));

    if ($valor === '') {
        return null;
    }

    if ($valor === '*' || $valor === '**') {
        return $valor;
    }

    return array_values(array_filter(array_map('trim', explode(',', $valor)), static fn (string $ip): bool => $ip !== ''));
};

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) use ($proxiesConfiaveis): void {
        $middleware->statefulApi();
        $middleware->trustProxies(at: $proxiesConfiaveis());
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
