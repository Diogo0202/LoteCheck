<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\Auth\Clock;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final readonly class DashboardQuery
{
    public function __construct(
        private Clock $clock,
        private DashboardQueryBuilder $builder,
    ) {}

    /** @return array<string, mixed> */
    public function dashboard(int $dias): array
    {
        [$inicio, $fim] = $this->intervalo($dias);
        $params = [$inicio, $fim];
        $totais = $this->linha($this->builder->totaisGerais(), $params);
        $ranking = $this->linhas($this->builder->rankingSupervisores(), $params);
        foreach ($ranking as $indice => &$supervisor) {
            $supervisor['posicao'] = $indice + 1;
        }
        unset($supervisor);

        return [
            'janela' => ['dias' => $dias, 'inicio' => $inicio, 'fim' => $fim],
            'kpis' => [
                'total_itens' => (int) $totais['total_itens'],
                'realizados' => (int) $totais['realizados'],
                'recusados' => (int) $totais['recusados'],
                'taxa_realizacao' => (float) $totais['taxa_realizacao'],
                'dia_recorde' => $this->primeiraLinha($this->builder->diaRecorde(), $params),
                'ajuste_top' => $this->primeiraLinha($this->builder->motivoTopRecusa(), $params),
                'supervisor_lider' => $ranking[0] ?? null,
            ],
            'ranking_supervisores' => $ranking,
            'top_atividades_realizadas' => $this->linhas($this->builder->atividadeTopRealizada(), $params),
            'por_dia_semana' => $this->linhas($this->builder->totaisPorDiaSemana(), $params),
            'evolucao_diaria' => $this->linhas($this->builder->evolucaoDiaria(), $params),
        ];
    }

    /** @return array<string, mixed>|null */
    public function historicoSupervisor(int $supervisorId, int $dias): ?array
    {
        if ($supervisorId < 1) {
            throw new InvalidArgumentException('O identificador do supervisor deve ser positivo.');
        }

        [$inicio, $fim] = $this->intervalo($dias);
        $supervisor = $this->primeiraLinha($this->builder->supervisorExiste(), [$supervisorId]);

        if ($supervisor === null) {
            return null;
        }

        $lotes = $this->linhas($this->builder->historicoLotes(), [$supervisorId, $inicio, $fim]);
        $totalItens = array_sum(array_column($lotes, 'total_itens'));
        $realizados = array_sum(array_column($lotes, 'realizados'));
        $recusados = array_sum(array_column($lotes, 'recusados'));

        return [
            'janela' => ['dias' => $dias, 'inicio' => $inicio, 'fim' => $fim],
            'supervisor' => $supervisor,
            'totais' => [
                'total_itens' => $totalItens,
                'realizados' => $realizados,
                'recusados' => $recusados,
                'taxa_realizacao' => $totalItens === 0 ? 0.0 : round(100 * $realizados / $totalItens, 2),
                'total_lotes' => count($lotes),
            ],
            'lotes' => $lotes,
        ];
    }

    /** @return array{0: string, 1: string} */
    private function intervalo(int $dias): array
    {
        if ($dias < 1 || $dias > 365) {
            throw new InvalidArgumentException('O intervalo deve estar entre 1 e 365 dias.');
        }

        $hoje = $this->clock->hoje()->setTimezone(new \DateTimeZone(Clock::FUSO))->setTime(0, 0);
        $inicio = $hoje->modify('-'.($dias - 1).' days');

        return [$inicio->format('Y-m-d'), $hoje->format('Y-m-d')];
    }

    /** @param list<mixed> $params
     *  @return array<string, mixed>
     */
    private function linha(string $sql, array $params): array
    {
        $row = DB::selectOne($sql, $params);

        return $row === null ? [] : $this->normalizarLinha($row);
    }

    /** @param list<mixed> $params
     *  @return array<string, mixed>|null
     */
    private function primeiraLinha(string $sql, array $params): ?array
    {
        $row = DB::selectOne($sql, $params);

        return $row === null ? null : $this->normalizarLinha($row);
    }

    /** @param list<mixed> $params
     *  @return list<array<string, mixed>>
     */
    private function linhas(string $sql, array $params): array
    {
        return array_map(fn (object $row): array => $this->normalizarLinha($row), DB::select($sql, $params));
    }

    /** @return array<string, mixed> */
    private function normalizarLinha(object $row): array
    {
        return array_map(static function (mixed $value): mixed {
            if ($value instanceof \DateTimeInterface) {
                return $value->format('Y-m-d');
            }

            if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
                return $value;
            }

            return $value;
        }, (array) $row);
    }
}
