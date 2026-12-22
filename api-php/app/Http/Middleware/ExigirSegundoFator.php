<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Application\Auth\SegundoFator;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

final class ExigirSegundoFator
{
    public function __construct(private readonly SegundoFator $segundoFator) {}

    public function handle(Request $request, Closure $proximo): Response
    {
        if (! $this->segundoFator->obrigatorio()) {
            return $proximo($request);
        }

        $usuario = $request->user();
        if ($usuario instanceof User && $request->hasSession() && $request->session()->get(SegundoFator::CONFIRMACAO) === $this->segundoFator->confirmacao($usuario)) {
            return $proximo($request);
        }

        if ($request->hasSession()) {
            Auth::guard('web')->logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->json(['message' => 'Entre novamente para confirmar o segundo fator.'], 401);
    }
}
