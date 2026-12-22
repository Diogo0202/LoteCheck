<?php

declare(strict_types=1);

use App\Domain\Repositories\CatalogoRepository;
use App\Infrastructure\Cache\CatalogoCache;
use App\Infrastructure\Persistence\Eloquent\SupervisorModel;
use App\Infrastructure\Persistence\PgCatalogoRepository;
use App\Models\User;
use Database\Seeders\CatalogoSeeder;

const ORIGEM_FRONT = ['Origin' => 'http://localhost:3000', 'Referer' => 'http://localhost:3000/'];

beforeEach(function (): void {
    $this->seed(CatalogoSeeder::class);
});

it('exige autenticação em /api/catalogos', function (): void {
    $this->getJson('/api/catalogos', ORIGEM_FRONT)->assertUnauthorized();
});

it('retorna as três listas sem SEM MATRÍCULA', function (): void {
    $resposta = $this->actingAs(User::factory()->create())
        ->getJson('/api/catalogos', ORIGEM_FRONT)
        ->assertOk()
        ->assertJsonStructure([
            'atividades' => [['id', 'nome']],
            'motivos_recusa' => [['id', 'descricao']],
            'supervisores' => [['id', 'nome']],
        ]);

    expect($resposta->json('atividades'))->toHaveCount(8)
        ->and($resposta->json('motivos_recusa'))->toHaveCount(3)
        ->and(json_encode($resposta->json(), JSON_UNESCAPED_UNICODE))->not->toContain('SEM MATRÍCULA');
});

it('ordena por nome e lista apenas supervisores ativos', function (): void {
    SupervisorModel::query()->where('nome', 'Supervisor Exemplo B')->update(['ativo' => false]);

    $nomes = collect($this->actingAs(User::factory()->create())
        ->getJson('/api/catalogos', ORIGEM_FRONT)
        ->json('supervisores'))->pluck('nome')->all();

    expect($nomes)->toBe(['Supervisor Exemplo A', 'Supervisor Exemplo C']);
});

it('encontra atividade e supervisor por nome normalizado', function (): void {
    $repositorio = app(CatalogoRepository::class);

    expect($repositorio)->toBeInstanceOf(PgCatalogoRepository::class)
        ->and($repositorio->atividadeIdPorNome('orientacao'))->toBeInt()
        ->and($repositorio->atividades()[$repositorio->atividadeIdPorNome('orientacao')])->toBe('ORIENTAÇÃO')
        ->and($repositorio->supervisorIdPorNome('supervisor exemplo a'))->toBeInt()
        ->and($repositorio->atividadeIdPorNome('inexistente'))->toBeNull();
});

it('verifica existência de motivo de recusa', function (): void {
    $repositorio = app(CatalogoRepository::class);
    $id = (int) array_key_first($repositorio->motivos());

    expect($repositorio->motivoExiste($id))->toBeTrue()
        ->and($repositorio->motivoExiste(999999))->toBeFalse();
});

it('resolve CatalogoCache como singleton', function (): void {
    expect(app(CatalogoCache::class))->toBe(app(CatalogoCache::class));
});

it('serve do cache até invalidar', function (): void {
    $usuario = User::factory()->create();
    $this->actingAs($usuario)->getJson('/api/catalogos', ORIGEM_FRONT)->assertOk();

    SupervisorModel::query()->create(['nome' => 'Novo Supervisor']);

    $antes = $this->actingAs($usuario)->getJson('/api/catalogos', ORIGEM_FRONT)->json('supervisores');
    app(CatalogoCache::class)->invalidar();
    $depois = $this->actingAs($usuario)->getJson('/api/catalogos', ORIGEM_FRONT)->json('supervisores');

    expect($antes)->toHaveCount(3)->and($depois)->toHaveCount(4);
});

it('responde preflight CORS para a origem do frontend', function (): void {
    $this->call('OPTIONS', '/api/catalogos', [], [], [], [
        'HTTP_ORIGIN' => 'http://localhost:3000',
        'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
    ])
        ->assertHeader('Access-Control-Allow-Origin', 'http://localhost:3000')
        ->assertHeader('Access-Control-Allow-Credentials', 'true');
});
