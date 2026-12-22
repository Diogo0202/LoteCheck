<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Registra no canal "seguranca" os eventos de autenticação, sem senha, credenciais completas
 * nem payload da requisição. Descoberto automaticamente pelo Laravel (métodos handle*).
 */
final class RegistrarEventoDeAutenticacao
{
    public function __construct(private readonly Request $request) {}

    public function handleFailed(Failed $evento): void
    {
        $this->registrar('auth.falha', $this->normalizarEmail($evento->credentials['email'] ?? null), $evento->user);
    }

    public function handleLogin(Login $evento): void
    {
        $this->registrar('auth.login', $this->emailDoUsuario($evento->user), $evento->user);
    }

    public function handleLogout(Logout $evento): void
    {
        $this->registrar('auth.logout', $this->emailDoUsuario($evento->user), $evento->user);
    }

    public function handleLockout(Lockout $evento): void
    {
        $email = $evento->request->input('email');

        $this->registrar('auth.bloqueio', $this->normalizarEmail($email), null, $evento->request);
    }

    private function registrar(string $evento, ?string $email, ?Authenticatable $usuario, ?Request $requisicao = null): void
    {
        $requisicao ??= $this->request;

        Log::channel('seguranca')->info($evento, [
            'evento' => $evento,
            'email' => $email,
            'usuario_id' => $usuario?->getAuthIdentifier(),
            'ip' => $requisicao->ip(),
            'user_agent' => $requisicao->userAgent(),
            'ocorrido_em' => now()->toIso8601String(),
        ]);
    }

    private function emailDoUsuario(?Authenticatable $usuario): ?string
    {
        return $usuario instanceof User ? $this->normalizarEmail($usuario->email) : null;
    }

    private function normalizarEmail(mixed $email): ?string
    {
        return is_string($email) && $email !== '' ? mb_strtolower(trim($email)) : null;
    }
}
