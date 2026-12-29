<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Application\Auth\SegundoFator;
use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AuthController extends Controller
{
    public function login(LoginRequest $request, SegundoFator $segundoFator): UserResource|JsonResponse
    {
        $credenciais = $request->safe()->only(['email', 'password']);

        if ($segundoFator->obrigatorio()) {
            abort_unless($request->hasSession(), 419, 'Abra a página de login novamente.');
            $guard = $this->guardWeb();
            if (! $guard->validate($credenciais)) {
                event(new Failed('web', $guard->getLastAttempted(), $credenciais));
                $this->senhaInvalida();
            }

            $usuario = $guard->getLastAttempted();
            abort_unless($usuario instanceof User, 401);
            $guard->getProvider()->rehashPasswordIfRequired($usuario, $credenciais);
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            $request->session()->put(SegundoFator::PENDENCIA, [
                ...$segundoFator->confirmacao($usuario),
                'credencial' => $guard->hashPasswordForCookie($usuario->getAuthPassword()),
                'expira' => now()->addMinutes(10)->timestamp,
            ]);

            return response()->json([
                'etapa' => $usuario->totp_segredo === null ? 'ativacao' : 'totp',
            ], 202)->header('Cache-Control', 'no-store');
        }

        if (! $this->guardWeb()->attempt($credenciais)) {
            $this->senhaInvalida();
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

    private function senhaInvalida(): never
    {
        throw ValidationException::withMessages(['email' => 'E-mail ou senha inválidos.']);
    }

    private function guardWeb(): SessionGuard
    {
        /** @var SessionGuard $guard */
        $guard = Auth::guard('web');

        return $guard;
    }
}
