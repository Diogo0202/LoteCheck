<?php

declare(strict_types=1);

require_once __DIR__.'/../Lotes/LoteTestSupport.php';

use App\Domain\Events\DomainEvent;
use App\Domain\Repositories\EventPublisher;
use App\Infrastructure\Persistence\Eloquent\ItemChamadoModel;
use App\Infrastructure\Persistence\Eloquent\ItemStatusHistoricoModel;
use App\Infrastructure\Persistence\Eloquent\OutboxEventModel;
use App\Models\User;

beforeEach(function (): void {
    $this->catalogo = semearCatalogo($this);
    $this->analista = User::factory()->analista()->create();
    $this->actingAs($this->analista, 'sanctum')
        ->postJson('/api/lotes', payloadLote($this->catalogo, 'tkt-000001007', 2))
        ->assertCreated();
    $this->itemId = (int) ItemChamadoModel::query()->orderBy('id')->value('id');
});

it('recusa o item: versao 2, historico com autor da sessao e outbox ItemRecusado', function (): void {
    $outro = User::factory()->analista()->create();

    $this->actingAs($this->analista, 'sanctum')
        ->patchJson("/api/itens/{$this->itemId}/status", [
            'realizado' => false,
            'motivo_recusa_id' => $this->catalogo['motivo'],
            'observacao' => 'abaixo do limite',
            'versao' => 1,
            'autor_id' => $outro->id,
        ])
        ->assertOk()
        ->assertJsonPath('data.versao', 2)
        ->assertJsonPath('data.realizado', false)
        ->assertJsonPath('data.motivo_recusa_id', $this->catalogo['motivo'])
        ->assertJsonPath('data.observacao', 'abaixo do limite');

    $item = ItemChamadoModel::query()->findOrFail($this->itemId);
    expect($item->realizado)->toBeFalse()
        ->and($item->versao)->toBe(2)
        ->and((int) $item->atualizado_por)->toBe($this->analista->id);

    $historico = ItemStatusHistoricoModel::query()->where('item_id', $this->itemId)->get();
    expect($historico)->toHaveCount(1)
        ->and($historico[0]->versao)->toBe(2)
        ->and($historico[0]->realizado_anterior)->toBeTrue()
        ->and($historico[0]->realizado_novo)->toBeFalse()
        ->and((int) $historico[0]->autor_id)->toBe($this->analista->id)
        ->and((int) $historico[0]->motivo_recusa_id)->toBe($this->catalogo['motivo'])
        ->and($historico[0]->observacao)->toBe('abaixo do limite');

    $evento = OutboxEventModel::query()->where('type', 'ItemRecusado')->get();
    expect($evento)->toHaveCount(1)
        ->and($evento[0]->aggregate_id)->toBe((string) $this->itemId)
        ->and($evento[0]->payload['autor_id'])->toBe($this->analista->id)
        ->and($evento[0]->payload['versao'])->toBe(2);
});

it('reabre o item: versao 3, motivo e observacao nulos, outbox ItemReaberto', function (): void {
    $this->actingAs($this->analista, 'sanctum')->patchJson("/api/itens/{$this->itemId}/status", [
        'realizado' => false, 'motivo_recusa_id' => $this->catalogo['motivo'], 'observacao' => 'x', 'versao' => 1,
    ])->assertOk();

    $this->actingAs($this->analista, 'sanctum')
        ->patchJson("/api/itens/{$this->itemId}/status", ['realizado' => true, 'versao' => 2])
        ->assertOk()
        ->assertJsonPath('data.versao', 3)
        ->assertJsonPath('data.realizado', true)
        ->assertJsonPath('data.motivo_recusa_id', null)
        ->assertJsonPath('data.observacao', null);

    $item = ItemChamadoModel::query()->findOrFail($this->itemId);
    expect($item->motivo_recusa_id)->toBeNull()->and($item->observacao)->toBeNull()->and($item->versao)->toBe(3);
    expect(OutboxEventModel::query()->where('type', 'ItemReaberto')->count())->toBe(1)
        ->and(ItemStatusHistoricoModel::query()->where('item_id', $this->itemId)->count())->toBe(2);
});

it('exige motivo ao recusar (422)', function (): void {
    $this->actingAs($this->analista, 'sanctum')
        ->patchJson("/api/itens/{$this->itemId}/status", ['realizado' => false, 'versao' => 1])
        ->assertStatus(422)
        ->assertJsonValidationErrors('motivo_recusa_id');

    expect(ItemChamadoModel::query()->findOrFail($this->itemId)->versao)->toBe(1)
        ->and(ItemStatusHistoricoModel::query()->count())->toBe(0);
});

it('devolve 409 com versao_atual quando a versao esta desatualizada', function (): void {
    $this->actingAs($this->analista, 'sanctum')->patchJson("/api/itens/{$this->itemId}/status", [
        'realizado' => false, 'motivo_recusa_id' => $this->catalogo['motivo'], 'versao' => 1,
    ])->assertOk();

    $this->actingAs($this->analista, 'sanctum')
        ->patchJson("/api/itens/{$this->itemId}/status", ['realizado' => true, 'versao' => 1])
        ->assertStatus(409)
        ->assertExactJson(['message' => 'Item alterado por outra pessoa', 'versao_atual' => 2]);

    expect(ItemChamadoModel::query()->findOrFail($this->itemId)->versao)->toBe(2)
        ->and(ItemStatusHistoricoModel::query()->count())->toBe(1);
});

it('proibe o gestor de alterar status (403)', function (): void {
    $this->actingAs(User::factory()->gestor()->create(), 'sanctum')
        ->patchJson("/api/itens/{$this->itemId}/status", [
            'realizado' => false, 'motivo_recusa_id' => $this->catalogo['motivo'], 'versao' => 1,
        ])
        ->assertForbidden();

    expect(ItemChamadoModel::query()->findOrFail($this->itemId)->versao)->toBe(1);
});

it('devolve 404 para item inexistente', function (): void {
    $this->actingAs($this->analista, 'sanctum')
        ->patchJson('/api/itens/999999/status', ['realizado' => true, 'versao' => 1])
        ->assertNotFound();
});

it('e atomico: falha no outbox desfaz item e historico', function (): void {
    $this->app->bind(EventPublisher::class, fn () => new class implements EventPublisher
    {
        public function publicar(DomainEvent ...$eventos): void
        {
            throw new RuntimeException('falha simulada no outbox');
        }
    });

    $this->actingAs($this->analista, 'sanctum')
        ->patchJson("/api/itens/{$this->itemId}/status", [
            'realizado' => false, 'motivo_recusa_id' => $this->catalogo['motivo'], 'versao' => 1,
        ])
        ->assertStatus(500);

    $item = ItemChamadoModel::query()->findOrFail($this->itemId);
    expect($item->versao)->toBe(1)->and($item->realizado)->toBeTrue()
        ->and(ItemStatusHistoricoModel::query()->count())->toBe(0)
        ->and(OutboxEventModel::query()->where('type', 'ItemRecusado')->count())->toBe(0);
});
