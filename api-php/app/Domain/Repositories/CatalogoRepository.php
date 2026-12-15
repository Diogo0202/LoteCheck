<?php

declare(strict_types=1);

namespace App\Domain\Repositories;

interface CatalogoRepository
{
    /** @return array<int,string> id => nome */
    public function atividades(): array;

    /** @return array<int,string> id => descrição */
    public function motivos(): array;

    /** @return array<int,string> id => nome */
    public function supervisores(): array;

    /** Comparação normalizada (sem acento/caixa). */
    public function atividadeIdPorNome(string $nome): ?int;

    /** Comparação normalizada (sem acento/caixa). */
    public function supervisorIdPorNome(string $nome): ?int;

    public function obterOuCriarSupervisor(string $nome): int;

    public function motivoExiste(int $id): bool;
}
