<?php

declare(strict_types=1);

use App\Application\UseCases\ObterDashboard;
use App\Application\UseCases\ObterHistoricoSupervisor;
use App\Domain\Auth\Clock;
use App\Infrastructure\Persistence\DashboardQuery;
use App\Infrastructure\Persistence\DashboardQueryBuilder;
use Illuminate\Support\Facades\DB;

function fixarRelogioDashboard(string $data): void
{
    $clock = Mockery::mock(Clock::class);
    $clock->shouldReceive('hoje')->andReturn(new DateTimeImmutable($data.' 00:00:00', new DateTimeZone(Clock::FUSO)));
    app()->instance(Clock::class, $clock);
    app()->instance(DashboardQueryBuilder::class, new DashboardQueryBuilder());
}

function inserirFatoDashboard(
    int $itemId,
    string $data,
    string $codigo,
    int $supervisorKey,
    int $atividadeKey,
    bool $realizado,
    ?int $motivoKey = null,
): void {
    DB::table('dw.fato_item_chamado')->insert([
        'item_id' => $itemId,
        'lote_codigo' => $codigo,
        'data_key' => (int) str_replace('-', '', $data),
        'supervisor_key' => $supervisorKey,
        'atividade_key' => $atividadeKey,
        'motivo_key' => $motivoKey,
        'realizado' => $realizado,
        'versao' => $realizado ? 1 : 2,
        'duracao_min' => 8,
        'flag_menor_5min' => false,
    ]);
}

it('agrega a janela inclusiva, desempata resultados e preenche a evolução diária', function (): void {
    fixarRelogioDashboard('2026-12-05');
    DB::table('dw.dim_supervisor')->insert([
        ['supervisor_key' => 101, 'supervisor_id' => 1, 'nome' => 'Ana'],
        ['supervisor_key' => 102, 'supervisor_id' => 2, 'nome' => 'Beto'],
    ]);
    DB::table('dw.dim_atividade')->insert([
        ['atividade_key' => 201, 'atividade_id' => 11, 'nome' => 'Apoio'],
        ['atividade_key' => 202, 'atividade_id' => 12, 'nome' => 'Visita'],
    ]);
    DB::table('dw.dim_motivo_recusa')->insert([
        ['motivo_key' => 301, 'motivo_recusa_id' => 21, 'descricao' => 'Pausa não batida'],
    ]);
    inserirFatoDashboard(1, '2026-12-03', 'LOTE-A', 101, 201, true);
    inserirFatoDashboard(2, '2026-12-05', 'LOTE-B', 102, 202, false, 301);
    inserirFatoDashboard(3, '2026-12-06', 'FUTURO', 101, 201, true);
    inserirFatoDashboard(4, '2026-12-02', 'FORA', 101, 201, true);

    $resultado = app(ObterDashboard::class)->executar(3);

    expect($resultado['janela'])->toBe(['dias' => 3, 'inicio' => '2026-12-03', 'fim' => '2026-12-05'])
        ->and($resultado['kpis']['total_itens'])->toBe(2)
        ->and($resultado['kpis']['realizados'])->toBe(1)
        ->and($resultado['kpis']['recusados'])->toBe(1)
        ->and($resultado['kpis']['taxa_realizacao'])->toBe(50.0)
        ->and($resultado['kpis']['dia_recorde']['data'])->toBe('2026-12-03')
        ->and($resultado['kpis']['ajuste_top']['descricao'])->toBe('Pausa não batida')
        ->and($resultado['kpis']['supervisor_lider']['nome'])->toBe('Ana')
        ->and($resultado['ranking_supervisores'][0]['posicao'])->toBe(1)
        ->and(count($resultado['por_dia_semana']))->toBe(7)
        ->and(array_column($resultado['evolucao_diaria'], 'data'))->toBe(['2026-12-03', '2026-12-04', '2026-12-05'])
        ->and($resultado['evolucao_diaria'][1]['total_itens'])->toBe(0);
});

it('retorna lotes e totais do supervisor somente com base no DW', function (): void {
    fixarRelogioDashboard('2026-12-05');
    DB::table('dw.dim_supervisor')->insert([
        ['supervisor_key' => 111, 'supervisor_id' => 9, 'nome' => 'Caio'],
    ]);
    DB::table('dw.dim_atividade')->insert([
        ['atividade_key' => 211, 'atividade_id' => 19, 'nome' => 'Orientação'],
    ]);
    inserirFatoDashboard(11, '2026-12-04', 'CH-002', 111, 211, true);
    inserirFatoDashboard(12, '2026-12-05', 'CH-001', 111, 211, false);

    $historico = app(ObterHistoricoSupervisor::class)->executar(9, 2);

    expect($historico['supervisor'])->toBe(['supervisor_id' => 9, 'nome' => 'Caio'])
        ->and($historico['totais'])->toBe([
            'total_itens' => 2,
            'realizados' => 1,
            'recusados' => 1,
            'taxa_realizacao' => 50.0,
            'total_lotes' => 2,
        ])
        ->and(array_column($historico['lotes'], 'codigo'))->toBe(['CH-001', 'CH-002'])
        ->and(app(DashboardQuery::class)->historicoSupervisor(404, 2))->toBeNull();
});

it('define zero de forma explícita quando a janela não tem fatos', function (): void {
    fixarRelogioDashboard('2026-12-05');

    $resultado = app(ObterDashboard::class)->executar(1);

    expect($resultado['kpis']['total_itens'])->toBe(0)
        ->and($resultado['kpis']['taxa_realizacao'])->toBe(0.0)
        ->and($resultado['kpis']['dia_recorde'])->toBeNull()
        ->and($resultado['kpis']['ajuste_top'])->toBeNull()
        ->and($resultado['kpis']['supervisor_lider'])->toBeNull()
        ->and($resultado['ranking_supervisores'])->toBe([])
        ->and($resultado['evolucao_diaria'][0]['total_itens'])->toBe(0);
});
