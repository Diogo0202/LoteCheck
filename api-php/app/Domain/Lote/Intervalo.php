<?php

declare(strict_types=1);

namespace App\Domain\Lote;

use App\Domain\Exceptions\ValorInvalidoException;

final readonly class Intervalo
{
    private const LIMITE_CURTO_MINUTOS = 5;

    private function __construct(
        private int $inicioSegundos,
        private int $fimSegundos,
    ) {
    }

    public static function de(string $horaInicio, string $horaFim): self
    {
        $inicio = self::paraSegundos($horaInicio, 'hora_inicio');
        $fim = self::paraSegundos($horaFim, 'hora_fim');

        if ($fim < $inicio) {
            throw new ValorInvalidoException('A hora final não pode ser anterior à hora inicial.');
        }

        return new self($inicio, $fim);
    }

    public function inicio(): string
    {
        return self::formatar($this->inicioSegundos);
    }

    public function fim(): string
    {
        return self::formatar($this->fimSegundos);
    }

    public function duracaoMinutos(): int
    {
        return intdiv($this->fimSegundos - $this->inicioSegundos, 60);
    }

    public function menorQueCincoMinutos(): bool
    {
        return $this->duracaoMinutos() < self::LIMITE_CURTO_MINUTOS;
    }

    private static function paraSegundos(string $hora, string $campo): int
    {
        if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)(?::([0-5]\d))?$/', trim($hora), $m) !== 1) {
            throw new ValorInvalidoException("Valor inválido para {$campo}: '{$hora}' (esperado HH:MM ou HH:MM:SS).");
        }

        return ((int) $m[1]) * 3600 + ((int) $m[2]) * 60 + (int) ($m[3] ?? 0);
    }

    private static function formatar(int $segundos): string
    {
        return sprintf('%02d:%02d:%02d', intdiv($segundos, 3600), intdiv($segundos % 3600, 60), $segundos % 60);
    }
}