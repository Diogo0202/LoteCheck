<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Application\Auth\SegundoFator;
use App\Models\User;
use Illuminate\Console\Command;
use InvalidArgumentException;

final class EmitirAtivacaoSegundoFator extends Command
{
    protected $signature = 'segundo-fator:emitir
        {email : E-mail exato da conta}
        {--recuperacao : Revoga o autenticador, os códigos de recuperação e as sessões anteriores}';

    protected $description = 'Emite um código de ativação de segundo fator após conferência de identidade';

    public function handle(SegundoFator $segundoFator): int
    {
        $usuario = User::query()->where('email', $this->argument('email'))->first();
        if ($usuario === null) {
            $this->error('Conta não encontrada.');

            return self::FAILURE;
        }

        $recuperacao = (bool) $this->option('recuperacao');
        $pergunta = $recuperacao
            ? 'A identidade foi conferida e a revogação do autenticador foi autorizada?'
            : 'A identidade desta pessoa foi conferida?';
        if (! $this->confirm($pergunta)) {
            return self::FAILURE;
        }

        try {
            $codigo = $segundoFator->emitir($usuario->id, $recuperacao);
        } catch (InvalidArgumentException $erro) {
            $this->error($erro->getMessage());

            return self::FAILURE;
        }

        $this->line($codigo);
        $this->info('Entregue o código somente à pessoa identificada. Validade de 7 dias.');

        return self::SUCCESS;
    }
}
