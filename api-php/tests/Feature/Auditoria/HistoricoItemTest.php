<?php

declare(strict_types=1);

require_once __DIR__.'/../Lotes/LoteTestSupport.php';

use App\Infrastructure\Persistence\Eloquent\ItemChamadoModel;
use App\Models\User;

it('lista o historico do item em ordem cronologica com o autor', function (): void {
    $catalogo = semearCatalogo($this);
    $analista = User::factory()->analista()->create(['nome' => 'Ana Auditora']);
    $this->actingAs($analista, 'sanctum')->postJson('/api/lotes', payloadLote($catalogo, 'tkt-000001008', 1))->assertCreated();
    $itemId = (int) ItemChamadoModel::query()->value('id');

    $this->actingAs($analista, 'sanctum')->patchJson("/api/itens/{$itemId}/status", [
        'realizado' => false, 'motivo_recusa_id' => $catalogo['motivo'], 'observacao' => 'obs', 'versao' => 1,
    ])->assertOk();
    $this->actingAs($analista, 'sanctum')->patchJson("/api/itens/{$itemId}/status", [
        'realizado' => true, 'versao' => 2,
    ])->assertOk();

    $gestor = User::factory()->gestor()->create();
    $this->actingAs($gestor, 'sanctum')
        ->getJson("/api/itens/{$itemId}/historico")
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonStructure(['data' => [['versao', 'realizado_anterior', 'realizado_novo', 'motivo_recusa_id', 'observacao', 'autor_id', 'autor_nome', 'ocorrido_em']]])
        ->assertJsonPath('data.0.versao', 2)
        ->assertJsonPath('data.0.realizado_anterior', true)
        ->assertJsonPath('data.0.realizado_novo', false)
        ->assertJsonPath('data.0.motivo_recusa_id', $catalogo['motivo'])
        ->assertJsonPath('data.0.autor_nome', 'Ana Auditora')
        ->assertJsonPath('data.1.versao', 3)
        ->assertJsonPath('data.1.realizado_novo', true)
        ->assertJsonPath('data.1.motivo_recusa_id', null);
});

it('devolve 404 para historico de item inexistente', function (): void {
    $this->actingAs(User::factory()->analista()->create(), 'sanctum')
        ->getJson('/api/itens/999999/historico')
        ->assertNotFound();
});
