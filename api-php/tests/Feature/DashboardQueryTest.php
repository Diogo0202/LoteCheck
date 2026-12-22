<?php

declare(strict_types=1);

use App\Application\UseCases\ObterDashboard;
use App\Application\UseCases\ObterHistoricoSupervisor;
use App\Domain\Auth\Clock;
use App\Infrastructure\Outbox\RehydratedDomainEvent;
use App\Infrastructure\Persistence\DashboardQuery;
use App\Infrastructure\Persistence\DashboardQueryBuilder;
use App\Infrastructure\Projections\FatoItemProjector;
use App\Infrastructure\Protecao\CifraDeCampo;
use App\Models\User;
use Database\Seeders\CatalogoSeeder;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Ramsey\Uuid\Uuid;

function fixarRelogioDashboard(string $data): void
{
    $clock = Mockery::mock(Clock::class);
    $clock->shouldReceive('hoje')->andReturn(new DateTimeImmutable($data.' 00:00:00', new DateTimeZone(Clock::FUSO)));
    app()->instance(Clock::class, $clock);
    app()->instance(DashboardQueryBuilder::class, new DashboardQueryBuilder);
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

    DB::enableQueryLog();
    $resultado = app(ObterDashboard::class)->executar(3);
    $consultas = DB::getQueryLog();
    DB::disableQueryLog();

    expect($consultas)->toHaveCount(1)
        ->and($resultado['janela'])->toBe(['dias' => 3, 'inicio' => '2026-12-03', 'fim' => '2026-12-05'])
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

it('conta matrículas por chamado e classifica as solicitações pela data local do registro', function (): void {
    fixarRelogioDashboard('2026-12-05');
    $this->seed(CatalogoSeeder::class);
    [$ana, $beto] = DB::table('supervisores')->orderBy('id')->limit(2)->get(['id', 'nome'])->all();
    $atividade = DB::table('catalogo_atividades')->value('id');
    $lucia = User::factory()->create(['nome' => 'Lúcia']);
    $paulo = User::factory()->create(['nome' => 'Paulo']);

    $projetor = app(FatoItemProjector::class);
    $proximoItem = 1;
    $proximoLote = 1;
    $criarChamado = function (string $codigo, string $data, int $supervisor, User $autor, array $itens) use ($atividade, $projetor, &$proximoItem, &$proximoLote): void {
        $linhas = [];
        foreach ($itens as [$matricula, $motivo]) {
            $linhas[] = [
                'item_id' => $proximoItem++,
                'matricula_cifrada' => app(CifraDeCampo::class)->cifrar($matricula),
                'matricula_hmac' => app(CifraDeCampo::class)->indice($matricula),
                'celula' => null,
                'motivo_ajuste' => $motivo,
                'data_atividade' => '2026-11-20',
                'atividade_id' => $atividade,
                'realizado' => true,
                'versao' => 1,
                'duracao_min' => 15,
                'flag_menor_5min' => false,
            ];
        }

        $projetor->projetar(new RehydratedDomainEvent(
            Uuid::uuid4()->toString(),
            'LoteRegistrado',
            'lote',
            $codigo,
            1,
            $autor->id,
            new DateTimeImmutable($data),
            [
                'lote_id' => $proximoLote++,
                'codigo' => $codigo,
                'supervisor_id' => $supervisor,
                'data_registro' => $data,
                'autor_id' => $autor->id,
                'itens' => $linhas,
            ],
        ));
    };

    $criarChamado('CH-A', '2026-12-03T03:00:00+00:00', $ana->id, $lucia, [
        ['001', 'Orientação'], ['001', '  orientação '], ['002', 'Orientação'],
        ['003', 'Atraso  no registro'], ['004', null],
    ]);
    $criarChamado('CH-B', '2026-12-04T02:59:59+00:00', $beto->id, $paulo, [['001', '  ']]);
    $criarChamado('CH-C', '2026-12-06T02:59:59+00:00', $beto->id, $paulo, [
        ['005', 'Atraso no registro'], ['006', 'Atraso no registro'],
    ]);
    $criarChamado('CH-ANTES', '2026-12-03T02:59:59+00:00', $beto->id, $paulo, [['007', 'Fora da janela']]);
    $criarChamado('CH-DEPOIS', '2026-12-06T03:00:00+00:00', $beto->id, $paulo, [['008', 'Fora da janela']]);

    Sanctum::actingAs($lucia);

    $this->getJson('/api/dashboard?dias=3')
        ->assertOk()
        ->assertJsonPath('solicitacoes.total_matriculas', 7)
        ->assertJsonPath('solicitacoes.dia_recorde', ['data' => '2026-12-03', 'total_matriculas' => 5])
        ->assertJsonPath('solicitacoes.motivo_dia_recorde', ['motivo' => 'Orientação', 'total_matriculas' => 2])
        ->assertJsonPath('solicitacoes.motivo_lider', ['motivo' => 'Atraso no registro', 'total_matriculas' => 3])
        ->assertJsonPath('solicitacoes.supervisores', [
            ['id' => $ana->id, 'nome' => $ana->nome, 'total_matriculas' => 4],
            ['id' => $beto->id, 'nome' => $beto->nome, 'total_matriculas' => 3],
        ])
        ->assertJsonPath('solicitacoes.autor_lider', ['id' => $lucia->id, 'nome' => 'Lúcia', 'total_matriculas' => 4]);
});

it('define zero de forma explícita quando a janela não tem fatos', function (): void {
    fixarRelogioDashboard('2026-12-05');

    $resultado = app(ObterDashboard::class)->executar(1);

    expect($resultado['kpis']['total_itens'])->toBe(0)
        ->and($resultado['solicitacoes'])->toBe([
            'total_matriculas' => 0,
            'dia_recorde' => null,
            'motivo_dia_recorde' => null,
            'motivo_lider' => null,
            'supervisores' => [],
            'autor_lider' => null,
        ])
        ->and($resultado['kpis']['taxa_realizacao'])->toBe(0.0)
        ->and($resultado['kpis']['dia_recorde'])->toBeNull()
        ->and($resultado['kpis']['ajuste_top'])->toBeNull()
        ->and($resultado['kpis']['supervisor_lider'])->toBeNull()
        ->and($resultado['ranking_supervisores'])->toBe([])
        ->and($resultado['evolucao_diaria'][0]['total_itens'])->toBe(0);
});
