<?php

declare(strict_types=1);

use App\Domain\Auth\Clock;
use App\Infrastructure\Outbox\OutboxRelay;
use App\Models\User;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;

require_once __DIR__.'/LoteTestSupport.php';

it('vincula planilha e TKT e conta cada matrícula uma vez por chamado para o autor e o supervisor', function (): void {
    $autor = User::factory()->analista()->create();
    $this->actingAs($autor, 'sanctum');

    $arquivo = [
        'codigo_id_chamado' => 'TKT-000001011',
        'supervisor_nome' => 'Lúcia Supervisora',
        'nome_planilha' => 'pausas.xlsx',
        'itens' => [
            ['linha_planilha' => 2, 'matricula' => '001', 'data_atividade' => '2026-12-04', 'motivo_ajuste' => 'Pausa'],
            ['linha_planilha' => 3, 'matricula' => '001', 'data_atividade' => '2026-12-05', 'motivo_ajuste' => 'Ajuste'],
            ['linha_planilha' => 4, 'matricula' => '002', 'data_atividade' => '2026-12-05', 'motivo_ajuste' => 'Pausa'],
        ],
    ];

    $supervisor = $this->postJson('/api/lotes', $arquivo)
        ->assertCreated()
        ->assertJsonPath('data.codigo_id_chamado', 'tkt-000001011')
        ->assertJsonPath('data.total_matriculas', 2)
        ->assertJsonPath('data.nome_planilha', 'pausas.xlsx')
        ->assertJsonPath('data.itens.0.duracao_min', null)
        ->json('data.supervisor_id');

    $this->getJson('/api/lotes/TKT-000001011')->assertOk()
        ->assertJsonPath('data.nome_planilha', 'pausas.xlsx')
        ->assertJsonPath('data.total_matriculas', 2);
    $this->getJson('/api/me')->assertOk()->assertJsonPath('total_matriculas', 2);
    $this->postJson('/api/lotes', $arquivo)->assertConflict();

    $arquivo['codigo_id_chamado'] = 'tkt-000001012';
    $arquivo['supervisor_nome'] = 'lucia supervisora';
    $arquivo['itens'] = [$arquivo['itens'][0]];
    $this->postJson('/api/lotes', $arquivo)->assertCreated()->assertJsonPath('data.supervisor_id', $supervisor);
    $this->getJson('/api/me')->assertOk()->assertJsonPath('total_matriculas', 3);
    $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('solicitacoes.total_matriculas', 0);

    expect(app(OutboxRelay::class)->processarPendentes())->toBe(2);
    $this->getJson('/api/dashboard')->assertOk()
        ->assertJsonPath('solicitacoes.total_matriculas', 3)
        ->assertJsonPath('solicitacoes.supervisores.0.total_matriculas', 3)
        ->assertJsonPath('solicitacoes.autor_lider.id', $autor->id);

    $this->actingAs(User::factory()->analista()->create(), 'sanctum')
        ->getJson('/api/me')->assertOk()->assertJsonPath('total_matriculas', 0);
});

it('reconcilia o painel com o lote depois da importação, recusa e reabertura', function (): void {
    $catalogo = semearCatalogo($this);
    $analista = User::factory()->analista()->create();
    $agora = new DateTimeImmutable('2026-12-06 11:00:00', new DateTimeZone(Clock::FUSO));
    $clock = Mockery::mock(Clock::class);
    $clock->shouldReceive('agora')->andReturn($agora);
    $clock->shouldReceive('hoje')->andReturn($agora->setTime(0, 0));
    $this->app->instance(Clock::class, $clock);
    $relay = app(OutboxRelay::class);

    $this->getJson('/api/dashboard')->assertUnauthorized();
    $this->actingAs($analista, 'sanctum');

    $id = $this->postJson('/api/lotes', payloadLote($catalogo, 'tkt-000001009'))
        ->assertCreated()
        ->json('data.itens.0.id');

    expect($relay->processarPendentes())->toBe(1);
    $this->getJson('/api/dashboard?dias=90')->assertOk()
        ->assertJsonPath('kpis.realizados', 2)
        ->assertJsonPath('kpis.recusados', 0)
        ->assertJsonPath('kpis.taxa_realizacao', 100);

    $this->patchJson("/api/itens/{$id}/status", [
        'realizado' => false,
        'motivo_recusa_id' => $catalogo['motivo'],
        'observacao' => 'Intervalo conferido',
        'versao' => 1,
    ])->assertOk();
    expect($relay->processarPendentes())->toBe(1);
    $this->getJson('/api/dashboard')->assertOk()
        ->assertJsonPath('kpis.realizados', 1)
        ->assertJsonPath('kpis.recusados', 1);

    $this->patchJson("/api/itens/{$id}/status", ['realizado' => true, 'versao' => 2])->assertOk();
    expect($relay->processarPendentes())->toBe(1);
    $this->getJson('/api/dashboard')->assertOk()
        ->assertJsonPath('kpis.realizados', 2)
        ->assertJsonPath('kpis.recusados', 0);
    $this->getJson('/api/lotes/tkt-000001009')->assertOk()
        ->assertJsonPath('data.itens.0.versao', 3)
        ->assertJsonPath('data.itens.0.realizado', true);
    $this->getJson('/api/supervisores/'.$catalogo['supervisor'].'/historico?dias=90')->assertOk()
        ->assertJsonPath('lotes.0.codigo', 'tkt-000001009')
        ->assertJsonPath('lotes.0.realizados', 2);
    $this->getJson('/api/dashboard?dias=0')->assertUnprocessable();
});

it('entrega XLSX auditado ao gestor com matrícula e texto íntegros', function (): void {
    $catalogo = semearCatalogo($this);
    $payload = payloadLote($catalogo, 'tkt-000001010', 1);
    $payload['itens'][0]['matricula'] = '001234';
    $payload['itens'][0]['motivo_ajuste'] = '=1+1';

    $this->getJson('/api/lotes/tkt-000001010/export.xlsx')->assertUnauthorized();
    $this->actingAs(User::factory()->analista()->create(), 'sanctum');
    $id = $this->postJson('/api/lotes', $payload)->assertCreated()->json('data.itens.0.id');
    $this->patchJson("/api/itens/{$id}/status", [
        'realizado' => false,
        'motivo_recusa_id' => $catalogo['motivo'],
        'observacao' => 'Conferido',
        'versao' => 1,
    ])->assertOk();

    $this->actingAs(User::factory()->gestor()->create(), 'sanctum');
    $download = $this->get('/api/lotes/tkt-000001010/export.xlsx')
        ->assertOk()
        ->assertDownload('lote-tkt-000001010.xlsx');

    $arquivo = tempnam(sys_get_temp_dir(), 'lotecheck-');
    expect($arquivo)->not->toBeFalse();
    try {
        file_put_contents($arquivo, $download->streamedContent());
        $planilha = IOFactory::createReader('Xlsx')->load($arquivo);
        $aba = $planilha->getActiveSheet();
        expect($aba->getCell('A2')->getValue())->toBe('001234')
            ->and($aba->getCell('G2')->getValue())->toBe('=1+1')
            ->and($aba->getCell('G2')->getDataType())->toBe(DataType::TYPE_STRING)
            ->and($aba->getCell('H2')->getValue())->toBe('Recusado')
            ->and($aba->getCell('I2')->getValue())->toBe('INFERIOR A 5 MINUTOS')
            ->and($aba->getCell('J2')->getValue())->toBe('Conferido')
            ->and($aba->getCell('K2')->getValue())->toBe(2);
        $planilha->disconnectWorksheets();
    } finally {
        unlink($arquivo);
    }
});
