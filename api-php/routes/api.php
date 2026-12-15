<?php

declare(strict_types=1);

use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\CatalogoController;
use App\Http\Controllers\CryptoPublicKeysController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExportarLoteController;
use App\Http\Controllers\HistoricoSupervisorController;
use App\Http\Controllers\ItemHistoricoController;
use App\Http\Controllers\ItemStatusController;
use App\Http\Controllers\LoteController;
use Illuminate\Support\Facades\Route;

Route::get('/crypto/public-keys', CryptoPublicKeysController::class)->name('crypto.public');

// Frente D — autenticação (Sanctum SPA) e catálogos.
Route::post('/login', [AuthController::class, 'login'])->name('login');

Route::middleware('auth:sanctum')->group(function (): void {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/me', [AuthController::class, 'me'])->name('me');
    Route::get('/catalogos', [CatalogoController::class, 'index'])->name('catalogos.index');
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard.index');
    Route::get('/supervisores/{supervisorId}/historico', [HistoricoSupervisorController::class, 'show'])
        ->whereNumber('supervisorId')->name('supervisores.historico');

    // Frente C — lotes e auditoria.
    Route::get('/lotes', [LoteController::class, 'index'])->name('lotes.index');
    Route::post('/lotes', [LoteController::class, 'store'])->name('lotes.store');
    Route::get('/lote', [LoteController::class, 'show'])->name('lotes.por-codigo');
    Route::get('/lotes/{codigo}/export.xlsx', ExportarLoteController::class)->name('lotes.export');
    Route::get('/lotes/{codigo}', [LoteController::class, 'show'])->where('codigo', '.+')->name('lotes.show');
    Route::patch('/itens/{id}/status', [ItemStatusController::class, 'update'])->whereNumber('id')->name('itens.status');
    Route::get('/itens/{id}/historico', [ItemHistoricoController::class, 'index'])->whereNumber('id')->name('itens.historico');
});
