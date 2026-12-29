<?php

declare(strict_types=1);

require_once __DIR__.'/LoteTestSupport.php';

use App\Infrastructure\Persistence\Eloquent\LoteChamadoModel;
use App\Models\User;

it('retorna o lote com a estrutura esperada para analista e gestor', function (): void {
    $catalogo = semearCatalogo($this);
    $analista = User::factory()->analista()->create();
    $this->actingAs($analista, 'sanctum')->postJson('/api/lotes', payloadLote($catalogo, 'tkt-000001006', 2))->assertCreated();

    foreach ([$analista, User::factory()->gestor()->create()] as $usuario) {
        $this->actingAs($usuario, 'sanctum')
            ->getJson('/api/lotes/tkt-000001006')
            ->assertOk()
            ->assertJsonPath('data.codigo_id_chamado', 'tkt-000001006')
            ->assertJsonPath('data.total_itens', 2)
            ->assertJsonStructure(['data' => [
                'id', 'codigo_id_chamado', 'supervisor_id', 'data_registro', 'criado_por', 'total_itens',
                'itens' => [['id', 'linha_planilha', 'matricula', 'celula', 'data_atividade', 'hora_inicio', 'hora_fim',
                    'atividade_id', 'motivo_ajuste', 'realizado', 'motivo_recusa_id', 'observacao', 'versao',
                    'duracao_min', 'flag_menor_5min']],
            ]]);
    }
});

it('devolve 404 para lote inexistente', function (): void {
    $this->actingAs(User::factory()->analista()->create(), 'sanctum')
        ->getJson('/api/lotes/NAO-EXISTE')
        ->assertNotFound();
});

it('consulta um lote antigo com barra no código', function (string $codigoLegado, string $rota): void {
    $catalogo = semearCatalogo($this);
    $analista = User::factory()->analista()->create();
    $codigoOriginal = 'tkt-000001007';

    $this->actingAs($analista, 'sanctum')
        ->postJson('/api/lotes', payloadLote($catalogo, $codigoOriginal, 1))
        ->assertCreated();

    LoteChamadoModel::query()->where('codigo_id_chamado', $codigoOriginal)
        ->update(['codigo_id_chamado' => $codigoLegado]);

    $this->getJson($rota.rawurlencode($codigoLegado))
        ->assertOk()
        ->assertJsonPath('data.codigo_id_chamado', $codigoLegado)
        ->assertJsonCount(1, 'data.itens');

    $this->get('/api/lote/export.xlsx?codigo='.rawurlencode($codigoLegado))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
})->with([
    'código no caminho' => ['OS/2026-001', '/api/lotes/'],
    'código que coincide com uma rota' => ['OS/export.xlsx', '/api/lote?codigo='],
]);
