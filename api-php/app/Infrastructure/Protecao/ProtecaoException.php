<?php

declare(strict_types=1);

namespace App\Infrastructure\Protecao;

use RuntimeException;

final class ProtecaoException extends RuntimeException
{
    public static function chaveAusente(string $variavel): self
    {
        return new self("A chave de proteção de campos não está configurada: defina {$variavel} (formato base64:...).");
    }

    public static function chaveInvalida(string $variavel): self
    {
        return new self("A chave de proteção de campos é inválida: {$variavel} deve ser base64 de exatamente 32 bytes.");
    }

    public static function valorIlegivel(): self
    {
        return new self('Não foi possível decifrar o campo protegido: valor adulterado ou chave incorreta.');
    }
}
