<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/LoteTestSupport.php';

it('exige sessão e retorna uma página vazia quando não há chamados', function (): void {
    $this->getJson('/api/lotes')->assertUnauthorized();

    $this->actingAs(User::factory()->analista()->create(), 'sanctum')
        ->getJson('/api/lotes')
        ->assertOk()
        ->assertExactJson(['data' => [], 'meta' => ['pagina' => 1, 'ultima_pagina' => 1, 'total' => 0]]);
});

it('lista chamados por data e id com os nomes e a contagem de matrículas por lote', function (): void {
    $catalogo = semearCatalogo($this);
    $autor = User::factory()->analista()->create(['nome' => 'Responsável pelo envio']);
    $supervisor = DB::table('supervisores')->where('id', $catalogo['supervisor'])->value('nome');

    $anteriores = [];
    for ($ordem = 1; $ordem <= 19; $ordem++) {
        $anteriores[] = [
            'codigo_id_chamado' => 'LEGADO-'.$ordem,
            'supervisor_id' => $catalogo['supervisor'],
            'criado_por' => $autor->id,
            'data_registro' => '2026-12-03 09:00:00-03',
        ];
    }
    DB::table('lotes_chamados')->insert($anteriores);

    $this->actingAs($autor, 'sanctum');
    $primeiro = payloadLote($catalogo, 'tkt-000000001');
    $this->postJson('/api/lotes', $primeiro)->assertCreated();

    $ultimo = payloadLote($catalogo, 'tkt-000000002', 3, ['nome_planilha' => 'pausas.xlsx']);
    $ultimo['itens'][2]['matricula'] = $ultimo['itens'][0]['matricula'];
    $this->postJson('/api/lotes', $ultimo)->assertCreated();
    DB::table('lotes_chamados')->whereIn('codigo_id_chamado', ['tkt-000000001', 'tkt-000000002'])
        ->update(['data_registro' => '2026-12-04 10:02:00-03']);

    $this->actingAs(User::factory()->gestor()->create(), 'sanctum')
        ->getJson('/api/lotes')
        ->assertOk()
        ->assertJsonCount(20, 'data')
        ->assertJsonPath('meta', ['pagina' => 1, 'ultima_pagina' => 2, 'total' => 21])
        ->assertJsonPath('data.0.codigo_id_chamado', 'tkt-000000002')
        ->assertJsonPath('data.0.nome_planilha', 'pausas.xlsx')
        ->assertJsonPath('data.0.supervisor', $supervisor)
        ->assertJsonPath('data.0.autor', 'Responsável pelo envio')
        ->assertJsonPath('data.0.total_matriculas', 2)
        ->assertJsonMissingPath('data.0.itens')
        ->assertJsonPath('data.1.codigo_id_chamado', 'tkt-000000001')
        ->assertJsonPath('data.1.total_matriculas', 2);

    $this->getJson('/api/lotes?page=2')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('meta.pagina', 2)
        ->assertJsonPath('data.0.codigo_id_chamado', 'LEGADO-1')
        ->assertJsonPath('data.0.nome_planilha', null);
});
