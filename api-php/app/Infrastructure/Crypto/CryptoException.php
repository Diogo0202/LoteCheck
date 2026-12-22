<?php

declare(strict_types=1);

namespace App\Infrastructure\Crypto;

use RuntimeException;

final class CryptoException extends RuntimeException
{
    public static function invalidEnvelope(): self
    {
        return new self('Envelope criptográfico inválido.');
    }
}
