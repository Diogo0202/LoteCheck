<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AuthController extends Controller
{
    public function login(LoginRequest $request): UserResource
    {
        $credenciais = $request->safe()->only(['email', 'password']);

        if (! $this->guardWeb()->attempt($credenciais)) {
            throw ValidationException::withMessages([
                'email' => 'E-mail ou senha inválidos.',
            ]);
        }

        if ($request->hasSession()) {
            $request->session()->regenerate();
        }

        /** @var User $usuario */
        $usuario = $this->guardWeb()->user();

        return new UserResource($usuario);
    }

    public function logout(Request $request): Response
    {
        $this->guardWeb()->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->noContent();
    }

    public function me(Request $request): JsonResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();

        $totalMatriculas = DB::table('lotes_chamados as l')
            ->join('itens_chamado as i', 'i.lote_id', '=', 'l.id')
            ->where('l.criado_por', $usuario->id)
            ->selectRaw('count(DISTINCT (l.id, i.matricula_hmac)) AS total')
            ->value('total');

        return response()->json([
            ...(new UserResource($usuario))->resolve($request),
            'total_matriculas' => (int) $totalMatriculas,
        ]);
    }

    private function guardWeb(): StatefulGuard
    {
        /** @var StatefulGuard $guard */
        $guard = Auth::guard('web');

        return $guard;
    }
}
