<?php

declare(strict_types=1);

namespace App\Domain\Lote;

use App\Domain\Exceptions\ValorInvalidoException;

final readonly class CodigoChamado
{
    public const FORMATO_TKT = '/\Atkt-[0-9]{9}\z/i';

    private const TAMANHO_MAXIMO = 60;

    private function __construct(private string $valor)
    {
    }

    public static function de(string $valor): self
    {
        $limpo = trim($valor);

        if ($limpo === '') {
            throw new ValorInvalidoException('O código do chamado não pode ser vazio.');
        }

        if (mb_strlen($limpo) > self::TAMANHO_MAXIMO) {
            throw new ValorInvalidoException('O código do chamado excede ' . self::TAMANHO_MAXIMO . ' caracteres.');
        }

        return new self($limpo);
    }

    public function valor(): string
    {
        return $this->valor;
    }

    public function equals(self $outro): bool
    {
        return $this->valor === $outro->valor;
    }
}
