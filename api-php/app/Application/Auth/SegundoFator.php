<?php

declare(strict_types=1);

namespace App\Application\Auth;

use App\Models\User;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;
use OTPHP\TOTP;
use SensitiveParameter;

final class SegundoFator
{
    public const PENDENCIA = 'segundo_fator.pendencia';

    public const CONFIRMACAO = 'segundo_fator.confirmacao';

    private const PERIODO = 30;

    public function obrigatorio(): bool
    {
        $inicio = config('segundo-fator.obrigatorio_desde');
        if ($inicio === null || $inicio === '') {
            return false;
        }

        $data = is_string($inicio) ? DateTimeImmutable::createFromFormat(DATE_ATOM, $inicio) : false;
        if ($data === false || DateTimeImmutable::getLastErrors() !== false) {
            throw new LogicException('LOTECHECK_2FA_REQUIRED_FROM deve ter data, hora e fuso no formato ISO 8601.');
        }

        return now()->timestamp >= $data->getTimestamp();
    }

    /** @return array{usuario: int, versao: int} */
    public function confirmacao(User $usuario): array
    {
        return ['usuario' => $usuario->id, 'versao' => $usuario->segundo_fator_versao];
    }

    public function emitir(int $id, bool $recuperacao): string
    {
        return DB::transaction(function () use ($id, $recuperacao): string {
            $usuario = User::query()->lockForUpdate()->findOrFail($id);
            if ($usuario->totp_segredo !== null && ! $recuperacao) {
                throw new InvalidArgumentException('A conta já tem um autenticador. Solicite uma recuperação assistida.');
            }

            $codigo = $this->novoCodigo();
            $usuario->ativacao_hash = $this->hashCodigo($codigo);
            $usuario->ativacao_expira_em = now()->addDays(7);
            $usuario->segundo_fator_versao++;
            $usuario->totp_segredo = null;
            $usuario->totp_ultimo_passo = null;
            $usuario->recuperacao_hashes = null;
            $usuario->save();
            $this->auditar($usuario, $recuperacao ? 'recuperacao_assistida' : 'ativacao_emitida');

            return $codigo;
        });
    }

    public function consumirAtivacao(User $usuario, #[SensitiveParameter] string $codigo): void
    {
        DB::transaction(function () use ($usuario, $codigo): void {
            $atual = $this->bloquear($usuario);
            if ($atual->totp_segredo !== null || $atual->ativacao_hash === null
                || $atual->ativacao_expira_em === null || ! $atual->ativacao_expira_em->isFuture()
                || ! hash_equals($atual->ativacao_hash, $this->hashCodigo($codigo))) {
                $this->codigoInvalido();
            }

            $atual->ativacao_hash = null;
            $atual->ativacao_expira_em = null;
            $atual->save();
        });
    }

    public function consumirRecuperacao(User $usuario, #[SensitiveParameter] string $codigo): void
    {
        DB::transaction(function () use ($usuario, $codigo): void {
            $atual = $this->bloquear($usuario);
            $hashes = $atual->recuperacao_hashes ?? [];
            $hash = $this->hashCodigo($codigo);
            $restantes = array_values(array_filter($hashes, static fn (string $item): bool => ! hash_equals($item, $hash)));
            if ($atual->totp_segredo === null || count($hashes) === count($restantes)) {
                $this->codigoInvalido();
            }

            $atual->recuperacao_hashes = $restantes;
            $atual->save();
            $this->auditar($atual, 'codigo_recuperacao_consumido');
        });
    }

    /** @return array{User, list<string>} */
    public function cadastrar(User $usuario, #[SensitiveParameter] string $segredo, #[SensitiveParameter] string $codigo): array
    {
        return DB::transaction(function () use ($usuario, $segredo, $codigo): array {
            $atual = $this->bloquear($usuario);
            $passo = $this->passoAceito($segredo, $codigo);
            $codigos = [];
            for ($i = 0; $i < 8; $i++) {
                $codigos[] = $this->novoCodigo();
            }

            $atual->totp_segredo = $segredo;
            $atual->totp_ultimo_passo = $passo;
            $atual->segundo_fator_versao++;
            $atual->ativacao_hash = null;
            $atual->ativacao_expira_em = null;
            $atual->recuperacao_hashes = array_map($this->hashCodigo(...), $codigos);
            $atual->save();
            $this->auditar($atual, $usuario->totp_segredo === null ? 'autenticador_cadastrado' : 'autenticador_substituido');

            return [$atual, $codigos];
        });
    }

    public function verificar(User $usuario, #[SensitiveParameter] string $codigo): User
    {
        return DB::transaction(function () use ($usuario, $codigo): User {
            $atual = $this->bloquear($usuario);
            $segredo = $atual->totp_segredo;
            if ($segredo === null) {
                $this->codigoInvalido();
            }

            $atual->totp_ultimo_passo = $this->passoAceito($segredo, $codigo, $atual->totp_ultimo_passo);
            $atual->save();

            return $atual;
        });
    }

    private function bloquear(User $usuario): User
    {
        $atual = User::query()->lockForUpdate()->findOrFail($usuario->id);
        abort_unless($atual->segundo_fator_versao === $usuario->segundo_fator_versao, 401, 'Entre novamente para continuar.');

        return $atual;
    }

    private function passoAceito(#[SensitiveParameter] string $segredo, #[SensitiveParameter] string $codigo, ?int $ultimo = null): int
    {
        if ($segredo === '') {
            $this->codigoInvalido();
        }

        $totp = TOTP::createFromSecret($segredo);
        $passo = intdiv(now()->getTimestamp(), self::PERIODO);
        foreach ([$passo + 1, $passo, $passo - 1] as $candidato) {
            if ($candidato >= 0 && $candidato > ($ultimo ?? -1) && hash_equals($totp->at($candidato * self::PERIODO), $codigo)) {
                return $candidato;
            }
        }

        $this->codigoInvalido();
    }

    private function novoCodigo(): string
    {
        return implode('-', str_split(strtoupper(bin2hex(random_bytes(16))), 8));
    }

    private function hashCodigo(#[SensitiveParameter] string $codigo): string
    {
        return hash('sha256', strtoupper(str_replace(['-', ' '], '', $codigo)));
    }

    private function codigoInvalido(): never
    {
        throw ValidationException::withMessages(['codigo' => 'Código inválido, vencido ou já usado.']);
    }

    private function auditar(User $usuario, string $evento): void
    {
        Log::channel('seguranca')->info('segundo_fator.'.$evento, ['usuario_id' => $usuario->id]);
    }
}
