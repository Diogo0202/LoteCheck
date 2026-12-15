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
        $dados = $this->consultarSnapshot([
            'totais' => [$this->builder->totaisGerais(), $params],
            'ranking' => [$this->builder->rankingSupervisores(), $params],
            'dia_recorde' => [$this->builder->diaRecorde(), $params],
            'ajuste_top' => [$this->builder->motivoTopRecusa(), $params],
            'atividades' => [$this->builder->atividadeTopRealizada(), $params],
            'dias_semana' => [$this->builder->totaisPorDiaSemana(), $params],
            'evolucao' => [$this->builder->evolucaoDiaria(), $params],
            'solicitacoes' => [$this->builder->solicitacoes(), $params],
        ]);
        $totais = $dados['totais'][0];
        $ranking = $dados['ranking'];
        foreach ($ranking as $indice => &$supervisor) {
            $supervisor['posicao'] = $indice + 1;
        }
        unset($supervisor);

        return [
            'janela' => ['dias' => $dias, 'inicio' => $inicio, 'fim' => $fim],
            'solicitacoes' => $dados['solicitacoes'][0],
            'kpis' => [
                'total_itens' => (int) $totais['total_itens'],
                'realizados' => (int) $totais['realizados'],
                'recusados' => (int) $totais['recusados'],
                'taxa_realizacao' => (float) $totais['taxa_realizacao'],
                'dia_recorde' => $dados['dia_recorde'][0] ?? null,
                'ajuste_top' => $dados['ajuste_top'][0] ?? null,
                'supervisor_lider' => $ranking[0] ?? null,
            ],
            'ranking_supervisores' => $ranking,
            'top_atividades_realizadas' => $dados['atividades'],
            'por_dia_semana' => $dados['dias_semana'],
            'evolucao_diaria' => $dados['evolucao'],
        ];
    }

    /** @return array<string, mixed>|null */
    public function historicoSupervisor(int $supervisorId, int $dias): ?array
    {
        if ($supervisorId < 1) {
            throw new InvalidArgumentException('O identificador do supervisor deve ser positivo.');
        }

        [$inicio, $fim] = $this->intervalo($dias);
        $dados = $this->consultarSnapshot([
            'supervisor' => [$this->builder->supervisorExiste(), [$supervisorId]],
            'lotes' => [$this->builder->historicoLotes(), [$supervisorId, $inicio, $fim]],
        ]);
        $supervisor = $dados['supervisor'][0] ?? null;

        if ($supervisor === null) {
            return null;
        }

        $lotes = $dados['lotes'];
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

    /**
     * O PostgreSQL mantém o mesmo snapshot para todas as subconsultas da instrução.
     *
     * @param  array<string, array{string, list<int|string>}>  $consultas
     * @return array<string, list<array<string, mixed>>>
     */
    private function consultarSnapshot(array $consultas): array
    {
        $colunas = [];
        $parametros = [];
        foreach ($consultas as $nome => [$sql, $valores]) {
            $colunas[] = "array_to_json(ARRAY(SELECT row_to_json(linha) FROM ({$sql}) linha)) AS {$nome}";
            array_push($parametros, ...$valores);
        }

        $linha = DB::selectOne('SELECT '.implode(', ', $colunas), $parametros);
        $dados = [];
        foreach ($consultas as $nome => $_) {
            $dados[$nome] = json_decode($linha->{$nome}, true, flags: JSON_THROW_ON_ERROR);
        }

        return $dados;
    }
}
