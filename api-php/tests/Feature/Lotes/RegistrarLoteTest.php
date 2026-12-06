<?php

declare(strict_types=1);

require_once __DIR__.'/LoteTestSupport.php';

use App\Domain\Events\DomainEvent;
use App\Domain\Repositories\EventPublisher;
use App\Infrastructure\Persistence\Eloquent\ItemChamadoModel;
use App\Infrastructure\Persistence\Eloquent\LoteChamadoModel;
use App\Infrastructure\Persistence\Eloquent\OutboxEventModel;
use App\Models\User;

beforeEach(function (): void {
    $this->catalogo = semearCatalogo($this);
});

it('registra o lote com itens realizado=true versao=1 e grava LoteRegistrado no outbox', function (): void {
    $analista = User::factory()->analista()->create();

    $resposta = $this->actingAs($analista, 'sanctum')
        ->postJson('/api/lotes', payloadLote($this->catalogo, 'CH-1001', 2));

    $resposta->assertCreated()
        ->assertJsonPath('data.codigo_id_chamado', 'CH-1001')
        ->assertJsonPath('data.criado_por', $analista->id)
        ->assertJsonCount(2, 'data.itens')
        ->assertJsonPath('data.itens.0.realizado', true)
        ->assertJsonPath('data.itens.0.versao', 1)
        ->assertJsonPath('data.itens.0.duracao_min', 3)
        ->assertJsonPath('data.itens.0.flag_menor_5min', true)
        ->assertJsonPath('data.itens.1.duracao_min', 60)
        ->assertJsonPath('data.itens.1.flag_menor_5min', false);

    expect(LoteChamadoModel::query()->count())->toBe(1)
        ->and(ItemChamadoModel::query()->where('realizado', true)->where('versao', 1)->count())->toBe(2);

    $eventos = OutboxEventModel::query()->get();
    expect($eventos)->toHaveCount(1)
        ->and($eventos[0]->type)->toBe('LoteRegistrado')
        ->and($eventos[0]->aggregate_type)->toBe('lote')
        ->and($eventos[0]->published_at)->toBeNull()
        ->and($eventos[0]->payload['itens'])->toHaveCount(2)
        ->and($eventos[0]->payload['autor_id'])->toBe($analista->id);
});

it('devolve 409 quando o codigo_id_chamado ja existe', function (): void {
    $analista = User::factory()->analista()->create();
    $this->actingAs($analista, 'sanctum')->postJson('/api/lotes', payloadLote($this->catalogo, 'CH-DUP'))->assertCreated();

    $this->actingAs($analista, 'sanctum')
        ->postJson('/api/lotes', payloadLote($this->catalogo, 'CH-DUP'))
        ->assertStatus(409)
        ->assertJsonStructure(['message']);

    expect(LoteChamadoModel::query()->count())->toBe(1)
        ->and(OutboxEventModel::query()->count())->toBe(1);
});

it('rejeita com 422 listando as linhas sem matricula e nao grava nada', function (): void {
    $analista = User::factory()->analista()->create();
    $payload = payloadLote($this->catalogo, 'CH-INV', 3);
    $payload['itens'][1]['matricula'] = '';
    $payload['itens'][2]['matricula'] = '   ';

    $this->actingAs($analista, 'sanctum')
        ->postJson('/api/lotes', $payload)
        ->assertStatus(422)
        ->assertJsonPath('total_rejeitado', 2)
        ->assertJsonCount(2, 'erros')
        ->assertJsonPath('erros.0.linha', 3)
        ->assertJsonPath('erros.0.campo', 'matricula')
        ->assertJsonPath('erros.1.linha', 4)
        ->assertJsonStructure(['message', 'erros' => [['linha', 'campo', 'erro']], 'total_rejeitado']);

    expect(LoteChamadoModel::query()->count())->toBe(0)
        ->and(ItemChamadoModel::query()->count())->toBe(0)
        ->and(OutboxEventModel::query()->count())->toBe(0);
});

it('rejeita hora_fim anterior a hora_inicio com a linha afetada', function (): void {
    $analista = User::factory()->analista()->create();
    $payload = payloadLote($this->catalogo, 'CH-HORA', 1);
    $payload['itens'][0]['hora_inicio'] = '10:00';
    $payload['itens'][0]['hora_fim'] = '09:00';

    $this->actingAs($analista, 'sanctum')
        ->postJson('/api/lotes', $payload)
        ->assertStatus(422)
        ->assertJsonPath('erros.0.campo', 'hora_fim')
        ->assertJsonPath('total_rejeitado', 1);
});

it('proibe o gestor de importar lotes', function (): void {
    $gestor = User::factory()->gestor()->create();

    $this->actingAs($gestor, 'sanctum')
        ->postJson('/api/lotes', payloadLote($this->catalogo))
        ->assertForbidden();

    expect(LoteChamadoModel::query()->count())->toBe(0);
});

it('exige autenticacao', function (): void {
    $this->postJson('/api/lotes', payloadLote($this->catalogo))->assertUnauthorized();
});

it('e atomico: falha no outbox desfaz o lote inteiro', function (): void {
    $this->app->bind(EventPublisher::class, fn () => new class implements EventPublisher
    {
        public function publicar(DomainEvent ...$eventos): void
        {
            throw new RuntimeException('falha simulada no outbox');
        }
    });
    $analista = User::factory()->analista()->create();

    $this->actingAs($analista, 'sanctum')
        ->postJson('/api/lotes', payloadLote($this->catalogo, 'CH-ATOMICO'))
        ->assertStatus(500);

    expect(LoteChamadoModel::query()->count())->toBe(0)
        ->and(ItemChamadoModel::query()->count())->toBe(0)
        ->and(OutboxEventModel::query()->count())->toBe(0);
});
