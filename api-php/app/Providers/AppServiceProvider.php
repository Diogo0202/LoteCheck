<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(\App\Domain\Auth\Clock::class, \App\Infrastructure\Clock\SystemClock::class);
        $this->app->singleton(\App\Infrastructure\Crypto\CryptoKeyring::class, fn () => new \App\Infrastructure\Crypto\CryptoKeyring(
            config('crypto.keyring'),
            config('crypto.passphrases'),
        ));
        $this->app->singleton(\App\Infrastructure\Crypto\HybridCrypto::class, fn ($app) => new \App\Infrastructure\Crypto\HybridCrypto(
            $app->make(\App\Infrastructure\Crypto\CryptoKeyring::class),
            config('crypto.max_plaintext_bytes'),
        ));
        $this->app->bind(\App\Http\Middleware\EncryptApiTraffic::class, fn ($app) => new \App\Http\Middleware\EncryptApiTraffic(
            $app->make(\App\Infrastructure\Crypto\HybridCrypto::class),
            config('crypto.required'),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
