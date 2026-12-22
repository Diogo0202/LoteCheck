<?php

declare(strict_types=1);

/*
 * Escopo de acesso global (SEC-05): analista e gestor consultam TODOS os supervisores
 * até a matriz de acesso de produção ficar pronta. Este teste é o ponto de troca:
 * se o escopo for restringido, altere os asserts abaixo junto com LotePolicy.
 */

use App\Domain\Auth\Papel;
use App\Infrastructure\Outbox\OutboxRelay;
use App\Models\User;

require_once __DIR__.'/../Lotes/LoteTestSupport.php';

beforeEach(function (): void {
    $this->catalogo = semearCatalogo($this);
    $autor = User::factory()->analista()->create();
    $this->actingAs($autor, 'sanctum');

    $this->codigos = ['tkt-000002001', 'tkt-000002002'];
    $this->supervisores = [];
    foreach ([['Ana Escopo', $this->codigos[0]], ['Beto Escopo', $this->codigos[1]]] as [$nome, $codigo]) {
        $this->supervisores[] = $this->postJson('/api/lotes', payloadLote($this->catalogo, $codigo, 2, [
            'supervisor_id' => null,
            'supervisor_nome' => $nome,
        ]))->assertCreated()->json('data.supervisor_id');
    }
    expect(app(OutboxRelay::class)->processarPendentes())->toBe(2);

    $this->app['auth']->forgetGuards();
});

it('mostra os dois supervisores em todas as consultas para analista e gestor', function (Papel $papel): void {
    $usuario = User::factory()->create(['papel' => $papel]);
    $this->actingAs($usuario, 'sanctum');

    $this->getJson('/api/lotes')->assertOk()
        ->assertJsonPath('meta.total', 2)
        ->assertJsonCount(2, 'data');

    $painel = $this->getJson('/api/dashboard?dias=90')->assertOk()->json('solicitacoes.supervisores');
    expect(array_column($painel, 'id'))->toEqualCanonicalizing($this->supervisores);

    foreach ($this->codigos as $indice => $codigo) {
        $this->getJson("/api/lotes/{$codigo}")->assertOk()
            ->assertJsonPath('data.codigo_id_chamado', $codigo)
            ->assertJsonPath('data.supervisor_id', $this->supervisores[$indice]);

        $this->getJson("/api/supervisores/{$this->supervisores[$indice]}/historico")->assertOk()
            ->assertJsonPath('supervisor.supervisor_id', $this->supervisores[$indice]);

        $this->get("/api/lotes/{$codigo}/export.xlsx")->assertOk();
    }
})->with([
    'analista' => [Papel::Analista],
    'gestor' => [Papel::Gestor],
]);

it('nega ao gestor a importação e a alteração de status', function (): void {
    $itemId = (int) DB::table('itens_chamado')->orderBy('id')->value('id');
    $this->actingAs(User::factory()->gestor()->create(), 'sanctum');

    $this->postJson('/api/lotes', payloadLote($this->catalogo, 'tkt-000002003'))->assertForbidden();
    $this->patchJson("/api/itens/{$itemId}/status", ['realizado' => true, 'versao' => 1])->assertForbidden();
});
