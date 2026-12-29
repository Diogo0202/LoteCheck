<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Application\Auth\SegundoFator;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use OTPHP\TOTP;

final class SegundoFatorController extends Controller
{
    public function __construct(private readonly SegundoFator $segundoFator) {}

    public function estado(Request $request): JsonResponse
    {
        if ($this->segundoFator->obrigatorio()) {
            $usuario = $this->usuarioPendente($request);
            if ($usuario !== null) {
                return $this->estadoPendente($request, $usuario);
            }
        }

        $atual = $this->guard()->user();
        $confirmado = $atual instanceof User && (! $this->segundoFator->obrigatorio()
            || $request->hasSession() && $request->session()->get(SegundoFator::CONFIRMACAO) === $this->segundoFator->confirmacao($atual));

        return $this->resposta(['etapa' => $confirmado ? 'autenticado' : 'senha']);
    }

    public function ativar(Request $request): JsonResponse
    {
        $usuario = $this->exigirPendencia($request);
        $this->segundoFator->consumirAtivacao($usuario, $this->codigoLongo($request));

        return $this->iniciarCadastro($request, $usuario);
    }

    public function recuperar(Request $request): JsonResponse
    {
        $usuario = $this->exigirPendencia($request);
        abort_if($this->segredoPendente($request) !== null, 409, 'Conclua o cadastro do aplicativo.');
        $this->segundoFator->consumirRecuperacao($usuario, $this->codigoLongo($request));

        return $this->iniciarCadastro($request, $usuario);
    }

    public function confirmar(Request $request): JsonResponse
    {
        $usuario = $this->exigirPendencia($request);
        $codigo = $request->validate(['codigo' => ['required', 'string', 'regex:/^[0-9]{6}$/D']])['codigo'];
        $segredo = $this->segredoPendente($request);
        $codigos = null;
        if ($segredo === null) {
            $usuario = $this->segundoFator->verificar($usuario, $codigo);
        } else {
            [$usuario, $codigos] = $this->segundoFator->cadastrar($usuario, Crypt::decryptString($segredo), $codigo);
        }

        $request->session()->forget(SegundoFator::PENDENCIA);
        $this->guard()->login($usuario);
        $request->session()->put(SegundoFator::CONFIRMACAO, $this->segundoFator->confirmacao($usuario));

        return $this->resposta($codigos === null
            ? ['etapa' => 'autenticado']
            : ['etapa' => 'autenticado', 'codigos_recuperacao' => $codigos]);
    }

    private function usuarioPendente(Request $request): ?User
    {
        if (! $request->hasSession()) {
            return null;
        }

        $estado = $request->session()->get(SegundoFator::PENDENCIA);
        if (! is_array($estado) || ! is_int($estado['usuario'] ?? null)
            || ! is_string($estado['credencial'] ?? null) || ($estado['expira'] ?? 0) <= now()->timestamp) {
            return null;
        }

        $usuario = User::query()->find($estado['usuario']);

        if ($usuario === null || $usuario->segundo_fator_versao !== ($estado['versao'] ?? null)
            || ! hash_equals($this->guard()->hashPasswordForCookie($usuario->getAuthPassword()), $estado['credencial'])) {
            return null;
        }

        return $usuario;
    }

    private function exigirPendencia(Request $request): User
    {
        abort_unless($this->segundoFator->obrigatorio(), 404);
        $usuario = $this->usuarioPendente($request);
        abort_if($usuario === null, 401, 'Entre novamente para continuar.');

        return $usuario;
    }

    private function iniciarCadastro(Request $request, User $usuario): JsonResponse
    {
        $request->session()->put(SegundoFator::PENDENCIA.'.segredo', Crypt::encryptString(TOTP::generate()->getSecret()));
        $request->session()->put(SegundoFator::PENDENCIA.'.expira', now()->addMinutes(10)->timestamp);

        return $this->estadoPendente($request, $usuario);
    }

    private function estadoPendente(Request $request, User $usuario): JsonResponse
    {
        $segredo = $this->segredoPendente($request);
        if ($segredo === null) {
            return $this->resposta(['etapa' => $usuario->totp_segredo === null ? 'ativacao' : 'totp']);
        }

        $chave = Crypt::decryptString($segredo);
        abort_if($chave === '', 401, 'Entre novamente para continuar.');
        $rotulo = str_replace(':', ' ', $usuario->email) ?: 'Conta '.$usuario->id;
        $totp = TOTP::createFromSecret($chave)->withLabel($rotulo)->withIssuer('LoteCheck');

        return $this->resposta(['etapa' => 'cadastro', 'uri' => $totp->getProvisioningUri(), 'chave' => $chave]);
    }

    private function segredoPendente(Request $request): ?string
    {
        return $request->session()->get(SegundoFator::PENDENCIA.'.segredo');
    }

    private function codigoLongo(Request $request): string
    {
        return $request->validate(['codigo' => ['required', 'string', 'max:50']])['codigo'];
    }

    /** @param array{etapa: string, uri?: string, chave?: string, codigos_recuperacao?: list<string>} $dados */
    private function resposta(array $dados): JsonResponse
    {
        return response()->json($dados)->header('Cache-Control', 'no-store');
    }

    private function guard(): SessionGuard
    {
        /** @var SessionGuard $guard */
        $guard = Auth::guard('web');

        return $guard;
    }
}
