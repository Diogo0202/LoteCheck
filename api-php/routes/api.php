<?php

declare(strict_types=1);

use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\CatalogoController;
use App\Http\Controllers\ItemHistoricoController;
use App\Http\Controllers\ItemStatusController;
use App\Http\Controllers\LoteController;
use Illuminate\Support\Facades\Route;

// Frente D — autenticação (Sanctum SPA) e catálogos.
Route::post('/login', [AuthController::class, 'login'])->name('login');

Route::middleware('auth:sanctum')->group(function (): void {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/me', [AuthController::class, 'me'])->name('me');
    Route::get('/catalogos', [CatalogoController::class, 'index'])->name('catalogos.index');

    // Frente C — lotes e auditoria.
    Route::post('/lotes', [LoteController::class, 'store'])->name('lotes.store');
    Route::get('/lotes/{codigo}', [LoteController::class, 'show'])->name('lotes.show');
    Route::patch('/itens/{id}/status', [ItemStatusController::class, 'update'])->whereNumber('id')->name('itens.status');
    Route::get('/itens/{id}/historico', [ItemHistoricoController::class, 'index'])->whereNumber('id')->name('itens.historico');
});
