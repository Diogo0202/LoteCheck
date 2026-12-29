<?php

declare(strict_types=1);

use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\SegundoFatorController;
use App\Http\Controllers\CatalogoController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExportarLoteController;
use App\Http\Controllers\HistoricoSupervisorController;
use App\Http\Controllers\ItemHistoricoController;
use App\Http\Controllers\ItemStatusController;
use App\Http\Controllers\LoteController;
use App\Http\Middleware\ExigirSegundoFator;
use Illuminate\Support\Facades\Route;

// Frente D — autenticação (Sanctum SPA) e catálogos.
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login')->block()->name('login');
Route::get('/segundo-fator', [SegundoFatorController::class, 'estado'])->block();
Route::post('/segundo-fator/cancelar', [AuthController::class, 'logout'])->block();
Route::middleware('throttle:segundo-fator')->group(function (): void {
    Route::post('/segundo-fator/ativar', [SegundoFatorController::class, 'ativar'])->block();
    Route::post('/segundo-fator/confirmar', [SegundoFatorController::class, 'confirmar'])->block();
    Route::post('/segundo-fator/recuperar', [SegundoFatorController::class, 'recuperar'])->block();
});

Route::middleware(['auth:sanctum', ExigirSegundoFator::class])->group(function (): void {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/sessao', static fn () => response()->noContent()->header('Cache-Control', 'no-store'))->block();
    Route::get('/me', [AuthController::class, 'me'])->name('me');
    Route::get('/catalogos', [CatalogoController::class, 'index'])->name('catalogos.index');
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard.index');
    Route::get('/supervisores/{supervisorId}/historico', [HistoricoSupervisorController::class, 'show'])
        ->whereNumber('supervisorId')->name('supervisores.historico');

    // Frente C — lotes e auditoria.
    Route::get('/lotes', [LoteController::class, 'index'])->name('lotes.index');
    Route::post('/lotes', [LoteController::class, 'store'])->name('lotes.store');
    Route::get('/lote', [LoteController::class, 'show'])->name('lotes.por-codigo');
    Route::get('/lote/export.xlsx', ExportarLoteController::class)->name('lotes.export.por-codigo');
    Route::get('/lotes/{codigo}/export.xlsx', ExportarLoteController::class)->name('lotes.export');
    Route::get('/lotes/{codigo}', [LoteController::class, 'show'])->where('codigo', '.+')->name('lotes.show');
    Route::patch('/itens/{id}/status', [ItemStatusController::class, 'update'])->whereNumber('id')->name('itens.status');
    Route::get('/itens/{id}/historico', [ItemHistoricoController::class, 'index'])->whereNumber('id')->name('itens.historico');
});
