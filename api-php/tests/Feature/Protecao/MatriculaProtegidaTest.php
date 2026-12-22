<?php

declare(strict_types=1);

use App\Infrastructure\Outbox\OutboxRelay;
use App\Infrastructure\Protecao\CifraDeCampo;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;

require_once __DIR__.'/../Lotes/LoteTestSupport.php';

const MATRICULA_SECRETA = 'ZX-90817';

/** @return array<string, mixed> */
function loteComMatriculaSecreta(array $catalogo, string $codigo): array
{
    $payload = payloadLote($catalogo, $codigo, 3);
    $payload['itens'][0]['matricula'] = MATRICULA_SECRETA;
    $payload['itens'][1]['matricula'] = ' '.MATRICULA_SECRETA.' ';
    $payload['itens'][2]['matricula'] = 'ZX-11111';

    return $payload;
}

it('nunca guarda a matrícula em claro no OLTP, no outbox nem no DW', function (): void {
    $catalogo = semearCatalogo($this);
    $this->actingAs(User::factory()->analista()->create(), 'sanctum');

    $this->postJson('/api/lotes', loteComMatriculaSecreta($catalogo, 'tkt-000009001'))
        ->assertCreated()
        ->assertJsonPath('data.total_matriculas', 2)
        ->assertJsonPath('data.itens.0.matricula', MATRICULA_SECRETA);

    expect(DB::table('outbox_events')->whereRaw('payload::text LIKE ?', ['%ZX-%'])->exists())->toBeFalse();
    $payload = json_decode((string) DB::table('outbox_events')->value('payload'), true);
    expect($payload['itens'][0])->toHaveKeys(['matricula_cifrada', 'matricula_hmac'])
        ->not->toHaveKey('matricula');

    expect(app(OutboxRelay::class)->processarPendentes())->toBe(1);

    foreach (['itens_chamado', 'dw.dim_colaborador'] as $tabela) {
        $valores = DB::table($tabela)->pluck('matricula');
        expect($valores)->not->toBeEmpty();
        foreach ($valores as $valor) {
            expect($valor)->not->toContain('ZX-');
        }
    }
    expect(DB::table('dw.dim_colaborador')->count())->toBe(2)
        ->and(DB::table('itens_chamado')->distinct()->count('matricula_hmac'))->toBe(2)
        ->and(DB::table('dw.dim_colaborador')->where('matricula_hmac', app(CifraDeCampo::class)->indice(MATRICULA_SECRETA))->exists())->toBeTrue();
});

it('mantém as contagens por matrícula em /api/me, /api/lotes e /api/dashboard', function (): void {
    $catalogo = semearCatalogo($this);
    $this->actingAs(User::factory()->analista()->create(), 'sanctum');

    $this->postJson('/api/lotes', loteComMatriculaSecreta($catalogo, 'tkt-000009002'))->assertCreated();
    $this->postJson('/api/lotes', payloadLote($catalogo, 'tkt-000009003', 2))->assertCreated();
    app(OutboxRelay::class)->processarPendentes();

    $this->getJson('/api/me')->assertOk()->assertJsonPath('total_matriculas', 4);
    $this->getJson('/api/lotes')->assertOk()
        ->assertJsonPath('data.0.total_matriculas', 2)
        ->assertJsonPath('data.1.total_matriculas', 2);
    $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('solicitacoes.total_matriculas', 4);
});

it('exporta o XLSX com a matrícula original decifrada', function (): void {
    $catalogo = semearCatalogo($this);
    $this->actingAs(User::factory()->analista()->create(), 'sanctum');
    $this->postJson('/api/lotes', loteComMatriculaSecreta($catalogo, 'tkt-000009004'))->assertCreated();

    $this->actingAs(User::factory()->gestor()->create(), 'sanctum');
    $download = $this->get('/api/lotes/tkt-000009004/export.xlsx')->assertOk();

    $arquivo = tempnam(sys_get_temp_dir(), 'lotecheck-');
    try {
        file_put_contents($arquivo, $download->streamedContent());
        $planilha = IOFactory::createReader('Xlsx')->load($arquivo);
        $aba = $planilha->getActiveSheet();
        expect($aba->getCell('A2')->getValue())->toBe(MATRICULA_SECRETA)
            ->and($aba->getCell('A4')->getValue())->toBe('ZX-11111');
        $planilha->disconnectWorksheets();
    } finally {
        unlink($arquivo);
    }
});

it('recusa projetar evento com matrícula em claro e não cita o valor na mensagem', function (): void {
    $catalogo = semearCatalogo($this);
    $autor = User::factory()->analista()->create();
    DB::table('outbox_events')->insert([
        'id' => 'b158cb6e-a5c2-4c3e-93cc-fffd3135d199',
        'aggregate_type' => 'lote',
        'aggregate_id' => '1',
        'type' => 'LoteRegistrado',
        'payload' => json_encode([
            'lote_id' => 1, 'codigo' => 'LEGADO', 'supervisor_id' => $catalogo['supervisor'],
            'data_registro' => '2026-12-05T10:00:00-03:00', 'autor_id' => $autor->id,
            'itens' => [[
                'item_id' => 1, 'matricula' => MATRICULA_SECRETA, 'celula' => null, 'motivo_ajuste' => null,
                'data_atividade' => '2026-12-05', 'atividade_id' => $catalogo['atividade'], 'realizado' => true,
                'versao' => 1, 'duracao_min' => 10, 'flag_menor_5min' => false,
            ]],
        ]),
        'occurred_at' => now(),
    ]);

    expect(app(OutboxRelay::class)->processarPendentes())->toBe(0)
        ->and((string) DB::table('outbox_events')->value('last_error'))->not->toContain(MATRICULA_SECRETA)
        ->and(DB::table('dw.fato_item_chamado')->count())->toBe(0);
});
