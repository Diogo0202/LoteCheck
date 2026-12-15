<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Application\DTO\ItemInput;
use App\Application\DTO\RegistrarLoteInput;
use DateTimeImmutable;

final class LoteBuilder
{
    /** @param non-empty-list<int> $atividades */
    public function demonstracao(
        int $numero,
        int $supervisorId,
        array $atividades,
        DateTimeImmutable $hoje,
    ): RegistrarLoteInput {
        $itens = [];
        for ($linha = 0; $linha < 104; $linha++) {
            $dias = ($numero * 7 + $linha * ($numero % 4 + 1)) % 90;
            $dataAtividade = $hoje->modify("-{$dias} days")->format('Y-m-d');
            $hora = 8 + ($linha % 9);
            $duracao = 2 + (($linha + $numero) % 23);
            $itens[] = new ItemInput(
                linhaPlanilha: $linha + 2,
                matricula: sprintf('DEMO-%02d%03d', $numero, $linha + 1),
                celula: 'EQUIPE '.($numero % 4 + 1),
                dataAtividade: $dataAtividade,
                horaInicio: sprintf('%02d:00:00', $hora),
                horaFim: sprintf('%02d:%02d:00', $hora, $duracao),
                atividadeId: $atividades[($linha + $numero) % count($atividades)],
                motivoAjuste: 'Ajuste de demonstração',
            );
        }

        return new RegistrarLoteInput(sprintf('LOTECHECK-DEMO-%02d', $numero), $supervisorId, $itens);
    }
}
