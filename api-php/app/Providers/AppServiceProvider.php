<?php

declare(strict_types=1);

namespace App\Providers;

use App\Application\Auth\SegundoFator;
use App\Domain\Auth\Clock;
use App\Http\Middleware\EncryptApiTraffic;
use App\Infrastructure\Clock\SystemClock;
use App\Infrastructure\Crypto\CryptoKeyring;
use App\Infrastructure\Crypto\HybridCrypto;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * Os bindings de criptografia abaixo existem apenas para o código isolado do envelope
     * experimental (EncryptApiTraffic), que não faz parte do caminho normal da API desde a
     * decisão de 14/12/2026 (HTTPS atende à política de transporte). Os testes isolados e uma
     * eventual reativação dependem deles; veja docs/DELETION_LOG.md.
     */
    public function register(): void
    {
        $this->app->singleton(Clock::class, SystemClock::class);
        $this->app->singleton(CryptoKeyring::class, fn () => new CryptoKeyring(
            config('crypto.keyring'),
            config('crypto.passphrases'),
        ));
        $this->app->singleton(HybridCrypto::class, fn ($app) => new HybridCrypto(
            $app->make(CryptoKeyring::class),
            config('crypto.max_plaintext_bytes'),
        ));
        $this->app->bind(EncryptApiTraffic::class, fn ($app) => new EncryptApiTraffic(
            $app->make(HybridCrypto::class),
            config('crypto.required'),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (! $this->app->environment(['local', 'testing'])) {
            URL::forceScheme('https');
        }

        $this->registrarLimitadorDeLogin();
        RateLimiter::for('segundo-fator', static function (Request $request): array {
            $usuario = $request->hasSession() ? $request->session()->get(SegundoFator::PENDENCIA.'.usuario') : null;
            $limites = [Limit::perMinute(20)->by('ip:'.$request->ip())];
            if (is_int($usuario)) {
                $limites[] = Limit::perMinute(5)->by('usuario:'.$usuario);
            }

            return $limites;
        });
    }

    /**
     * Limita o login a 5 tentativas por minuto para a mesma conta e IP, e a 20 por minuto por IP.
     * O excesso gera o evento Lockout (registrado no canal "seguranca") e uma resposta 429 em JSON
     * com o cabeçalho Retry-After.
     */
    private function registrarLimitadorDeLogin(): void
    {
        RateLimiter::for('login', function (Request $request): array {
            $email = Str::lower(trim((string) $request->input('email')));
            $resposta = function (Request $requisicao, array $cabecalhos): JsonResponse {
                event(new Lockout($requisicao));

                $segundos = (int) ($cabecalhos['Retry-After'] ?? 60);

                return response()->json([
                    'message' => "Muitas tentativas de login. Tente novamente em {$segundos} segundos.",
                ], 429, $cabecalhos);
            };

            return [
                Limit::perMinute(5)->by($email.'|'.$request->ip())->response($resposta),
                Limit::perMinute(20)->by((string) $request->ip())->response($resposta),
            ];
        });
    }
}
