<?php

declare(strict_types=1);

use App\Domain\Auth\Papel;
use App\Models\User;

const ORIGEM_SPA = ['Origin' => 'http://localhost:3000', 'Referer' => 'http://localhost:3000/login'];

it('autentica com credenciais válidas e devolve o usuário sem a senha', function (): void {
    $usuario = User::factory()->gestor()->create(['email' => 'gestor@exemplo.test', 'password' => 'segredo123']);

    $resposta = $this->postJson('/api/login', ['email' => 'gestor@exemplo.test', 'password' => 'segredo123'], ORIGEM_SPA);

    $resposta->assertOk()
        ->assertExactJson([
            'id' => $usuario->id,
            'nome' => $usuario->nome,
            'email' => 'gestor@exemplo.test',
            'papel' => Papel::Gestor->value,
        ]);
    $this->assertAuthenticatedAs($usuario, 'web');
});

it('retorna o papel em /me para usuário autenticado', function (): void {
    $usuario = User::factory()->analista()->create();

    $this->actingAs($usuario)
        ->getJson('/api/me', ORIGEM_SPA)
        ->assertOk()
        ->assertJsonPath('papel', 'analista')
        ->assertJsonPath('id', $usuario->id)
        ->assertJsonMissingPath('password');
});

it('rejeita credenciais inválidas com 422 e mensagem em português', function (): void {
    User::factory()->create(['email' => 'a@exemplo.test', 'password' => 'correta']);

    $this->postJson('/api/login', ['email' => 'a@exemplo.test', 'password' => 'errada'], ORIGEM_SPA)
        ->assertStatus(422)
        ->assertJsonPath('errors.email.0', 'E-mail ou senha inválidos.');

    $this->assertGuest('web');
});

it('valida campos obrigatórios no login', function (): void {
    $this->postJson('/api/login', [], ORIGEM_SPA)
        ->assertStatus(422)
        ->assertJsonValidationErrors(['email', 'password']);
});

it('retorna 401 em /me sem sessão', function (): void {
    $this->getJson('/api/me', ORIGEM_SPA)->assertUnauthorized();
});

it('encerra a sessão no logout', function (): void {
    $usuario = User::factory()->create();

    $this->actingAs($usuario)
        ->postJson('/api/logout', [], ORIGEM_SPA)
        ->assertNoContent();

    $this->assertGuest('web');
});
