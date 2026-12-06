<?php

declare(strict_types=1);

require_once __DIR__.'/LoteTestSupport.php';

use App\Models\User;

it('retorna o lote com a estrutura esperada para analista e gestor', function (): void {
    $catalogo = semearCatalogo($this);
    $analista = User::factory()->analista()->create();
    $this->actingAs($analista, 'sanctum')->postJson('/api/lotes', payloadLote($catalogo, 'CH-GET', 2))->assertCreated();

    foreach ([$analista, User::factory()->gestor()->create()] as $usuario) {
        $this->actingAs($usuario, 'sanctum')
            ->getJson('/api/lotes/CH-GET')
            ->assertOk()
            ->assertJsonPath('data.codigo_id_chamado', 'CH-GET')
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
