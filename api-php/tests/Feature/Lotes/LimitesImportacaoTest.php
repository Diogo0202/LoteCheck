<?php

declare(strict_types=1);

use App\Models\User;

require_once __DIR__.'/LoteTestSupport.php';

beforeEach(function (): void {
    $this->catalogo = semearCatalogo($this);
    config()->set('importacao.max_itens', 3);
    config()->set('importacao.max_texto', 20);
    $this->actingAs(User::factory()->analista()->create(), 'sanctum');
});

function nadaGravado(): void
{
    test()->assertDatabaseCount('lotes_chamados', 0);
    test()->assertDatabaseCount('itens_chamado', 0);
    test()->assertDatabaseCount('outbox_events', 0);
}

it('aceita exatamente o máximo de itens', function (): void {
    $this->postJson('/api/lotes', payloadLote($this->catalogo, 'tkt-000003001', 3))->assertCreated();
});

it('recusa itens acima do máximo com mensagem clara e sem gravar', function (): void {
    $this->postJson('/api/lotes', payloadLote($this->catalogo, 'tkt-000003002', 4))
        ->assertUnprocessable()
        ->assertJsonPath('message', 'A planilha tem linhas demais: o limite é de 3 linhas por chamado. Divida o arquivo e envie em chamados separados.')
        ->assertJsonPath('errors.itens.0', 'A planilha tem linhas demais: o limite é de 3 linhas por chamado. Divida o arquivo e envie em chamados separados.');

    nadaGravado();
});

it('recusa motivo_ajuste acima do limite e aceita o limite exato', function (): void {
    $payload = payloadLote($this->catalogo, 'tkt-000003003', 1);
    $payload['itens'][0]['motivo_ajuste'] = str_repeat('a', 21);

    $this->postJson('/api/lotes', $payload)
        ->assertUnprocessable()
        ->assertJsonPath('erros.0.campo', 'motivo_ajuste')
        ->assertJsonPath('erros.0.erro', 'O motivo da pausa deve ter no máximo 20 caracteres.');
    nadaGravado();

    $payload['itens'][0]['motivo_ajuste'] = str_repeat('a', 20);
    $this->postJson('/api/lotes', $payload)->assertCreated();
});

it('recusa matrícula com mais de 64 caracteres', function (): void {
    $payload = payloadLote($this->catalogo, 'tkt-000003004', 1);
    $payload['itens'][0]['matricula'] = str_repeat('9', 65);

    $this->postJson('/api/lotes', $payload)
        ->assertUnprocessable()
        ->assertJsonPath('erros.0.campo', 'matricula');
    nadaGravado();

    $payload['itens'][0]['matricula'] = str_repeat('9', 64);
    $this->postJson('/api/lotes', $payload)->assertCreated();
});
