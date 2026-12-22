<?php

declare(strict_types=1);

use App\Application\Auth\SegundoFator;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use OTPHP\TOTP;
use Tests\TestCase;

beforeEach(function (): void {
    config()->set('segundo-fator.obrigatorio_desde', '2026-12-17T12:00:00+00:00');
    config()->set('logging.channels.seguranca', ['driver' => 'null']);
    $this->travelTo(Carbon::parse('2026-12-17T12:00:10+00:00'));
});

function requisitarComSessao(
    TestCase $teste,
    ?string &$cookie,
    string $metodo,
    string $rota,
    array $dados = [],
): TestResponse {
    $nome = config('session.cookie');
    Auth::forgetGuards();
    Auth::shouldUse('web');
    app('session.store')->flush();
    $resposta = $teste->withUnencryptedCookie($nome, $cookie ?? '')->withCredentials()->json($metodo, $rota, $dados, [
        'Origin' => 'http://localhost:3000',
        'Referer' => 'http://localhost:3000/login',
    ]);
    $cookie = $resposta->getCookie($nome, false)?->getValue() ?? $cookie;

    return $resposta;
}

function entrarNoSegundoFator(TestCase $teste, ?string &$cookie, User $usuario): TestResponse
{
    return requisitarComSessao($teste, $cookie, 'POST', '/api/login', [
        'email' => $usuario->email,
        'password' => 'senha-de-teste',
    ]);
}

it('bloqueia painel e dados depois da senha e conclui o primeiro cadastro', function (string $papel): void {
    $usuario = User::factory()->{$papel}()->create(['password' => 'senha-de-teste']);
    $codigo = app(SegundoFator::class)->emitir($usuario->id, false);
    $cookie = null;

    entrarNoSegundoFator($this, $cookie, $usuario)->assertAccepted()->assertExactJson(['etapa' => 'ativacao']);
    $this->assertGuest('web');
    requisitarComSessao($this, $cookie, 'GET', '/api/sessao')->assertUnauthorized();
    requisitarComSessao($this, $cookie, 'GET', '/api/lotes')->assertUnauthorized();
    requisitarComSessao($this, $cookie, 'GET', '/api/segundo-fator')->assertExactJson(['etapa' => 'ativacao']);

    $cadastro = requisitarComSessao($this, $cookie, 'POST', '/api/segundo-fator/ativar', ['codigo' => $codigo])
        ->assertOk()->assertJsonPath('etapa', 'cadastro');
    $chave = $cadastro->json('chave');
    expect($cadastro->headers->get('Cache-Control'))->toContain('no-store');
    expect($usuario->fresh()->ativacao_hash)->toBeNull();
    requisitarComSessao($this, $cookie, 'GET', '/api/segundo-fator')->assertJsonPath('chave', $chave);

    $confirmacao = requisitarComSessao($this, $cookie, 'POST', '/api/segundo-fator/confirmar', [
        'codigo' => TOTP::createFromSecret($chave)->at(now()->timestamp),
    ])->assertOk()->assertJsonCount(8, 'codigos_recuperacao');

    expect(DB::table('users')->where('id', $usuario->id)->value('totp_segredo'))->not->toBe($chave);
    expect($usuario->fresh()->recuperacao_hashes)->not->toContain($confirmacao->json('codigos_recuperacao.0'));
    requisitarComSessao($this, $cookie, 'GET', '/api/sessao')->assertNoContent();
    requisitarComSessao($this, $cookie, 'GET', '/api/segundo-fator')->assertExactJson(['etapa' => 'autenticado']);
})->with(['analista', 'gestor']);

it('invalida uma sessão já aberta no horário configurado', function (): void {
    $this->travel(-1)->minutes();
    $usuario = User::factory()->create(['password' => 'senha-de-teste']);
    $cookie = null;
    entrarNoSegundoFator($this, $cookie, $usuario)->assertOk();
    requisitarComSessao($this, $cookie, 'GET', '/api/sessao')->assertNoContent();

    $this->travel(1)->minutes();
    requisitarComSessao($this, $cookie, 'GET', '/api/sessao')->assertUnauthorized();
    requisitarComSessao($this, $cookie, 'GET', '/api/lotes')->assertUnauthorized();
    requisitarComSessao($this, $cookie, 'GET', '/api/segundo-fator')->assertExactJson(['etapa' => 'senha']);
});

it('rejeita o código de ativação de outra conta, vencido ou já consumido', function (): void {
    $usuario = User::factory()->create(['password' => 'senha-de-teste']);
    $outro = User::factory()->create();
    $segundoFator = app(SegundoFator::class);
    $codigo = $segundoFator->emitir($usuario->id, false);
    $outraAtivacao = $segundoFator->emitir($outro->id, false);
    $cookie = null;

    entrarNoSegundoFator($this, $cookie, $usuario)->assertAccepted();
    requisitarComSessao($this, $cookie, 'POST', '/api/segundo-fator/ativar', ['codigo' => $outraAtivacao])
        ->assertUnprocessable()->assertJsonValidationErrors('codigo');

    $usuario->fresh()->forceFill(['ativacao_expira_em' => now()->subSecond()])->save();
    requisitarComSessao($this, $cookie, 'POST', '/api/segundo-fator/ativar', ['codigo' => $codigo])
        ->assertUnprocessable()->assertJsonValidationErrors('codigo');

    $codigo = $segundoFator->emitir($usuario->id, false);
    entrarNoSegundoFator($this, $cookie, $usuario)->assertAccepted();
    $outraSessao = null;
    entrarNoSegundoFator($this, $outraSessao, $usuario)->assertAccepted();
    requisitarComSessao($this, $cookie, 'POST', '/api/segundo-fator/ativar', ['codigo' => $codigo])->assertOk();
    requisitarComSessao($this, $outraSessao, 'POST', '/api/segundo-fator/ativar', ['codigo' => $codigo])
        ->assertUnprocessable()->assertJsonValidationErrors('codigo');
});

it('recusa TOTP fora da janela ou já aceito em outra sessão', function (): void {
    $segredo = TOTP::generate();
    $usuario = User::factory()->create(['password' => 'senha-de-teste', 'totp_segredo' => $segredo->getSecret()]);
    $cookie = null;
    $outro = null;
    entrarNoSegundoFator($this, $cookie, $usuario)->assertAccepted()->assertExactJson(['etapa' => 'totp']);
    entrarNoSegundoFator($this, $outro, $usuario)->assertAccepted();

    $codigosValidos = array_map(fn (int $desvio) => $segredo->at(now()->timestamp + $desvio), [-30, 0, 30]);
    $desvio = -60;
    while (in_array($segredo->at(now()->timestamp + $desvio), $codigosValidos, true)) {
        $desvio -= 30;
    }
    requisitarComSessao($this, $cookie, 'POST', '/api/segundo-fator/confirmar', [
        'codigo' => $segredo->at(now()->timestamp + $desvio),
    ])->assertUnprocessable();
    $dados = ['codigo' => $segredo->at(now()->timestamp)];
    requisitarComSessao($this, $cookie, 'POST', '/api/segundo-fator/confirmar', $dados)->assertOk();
    requisitarComSessao($this, $outro, 'POST', '/api/segundo-fator/confirmar', $dados)->assertUnprocessable();
});

it('limita verificações por conta mesmo entre sessões diferentes e expira a pendência', function (): void {
    $usuario = User::factory()->create(['password' => 'senha-de-teste']);
    $cookie = null;
    $outro = null;
    entrarNoSegundoFator($this, $cookie, $usuario)->assertAccepted();
    entrarNoSegundoFator($this, $outro, $usuario)->assertAccepted();
    for ($i = 0; $i < 5; $i++) {
        requisitarComSessao($this, $cookie, 'POST', '/api/segundo-fator/ativar', ['codigo' => 'invalido'])
            ->assertUnprocessable();
    }
    requisitarComSessao($this, $outro, 'POST', '/api/segundo-fator/ativar', ['codigo' => 'invalido'])
        ->assertTooManyRequests();

    $this->travel(10)->minutes();
    requisitarComSessao($this, $outro, 'POST', '/api/segundo-fator/ativar', ['codigo' => 'invalido'])
        ->assertUnauthorized();
});

it('consome um código de recuperação e invalida as sessões anteriores após a troca', function (): void {
    $totp = TOTP::generate();
    $recuperacao = bin2hex(random_bytes(16));
    $usuario = User::factory()->create([
        'password' => 'senha-de-teste',
        'totp_segredo' => $totp->getSecret(),
        'recuperacao_hashes' => [hash('sha256', strtoupper($recuperacao))],
    ]);
    $anterior = null;
    $cookie = null;
    $outraSessao = null;
    entrarNoSegundoFator($this, $anterior, $usuario)->assertAccepted();
    requisitarComSessao($this, $anterior, 'POST', '/api/segundo-fator/confirmar', ['codigo' => $totp->at(now()->timestamp)])->assertOk();
    entrarNoSegundoFator($this, $cookie, $usuario)->assertAccepted();
    entrarNoSegundoFator($this, $outraSessao, $usuario)->assertAccepted();
    $dados = ['codigo' => $recuperacao];

    $cadastro = requisitarComSessao($this, $cookie, 'POST', '/api/segundo-fator/recuperar', $dados)
        ->assertOk()->assertJsonPath('etapa', 'cadastro');
    requisitarComSessao($this, $outraSessao, 'POST', '/api/segundo-fator/recuperar', $dados)->assertUnprocessable();
    requisitarComSessao($this, $cookie, 'GET', '/api/sessao')->assertUnauthorized();
    requisitarComSessao($this, $cookie, 'POST', '/api/segundo-fator/confirmar', [
        'codigo' => TOTP::createFromSecret($cadastro->json('chave'))->at(now()->timestamp),
    ])->assertOk()->assertJsonCount(8, 'codigos_recuperacao');

    requisitarComSessao($this, $anterior, 'GET', '/api/sessao')->assertUnauthorized();
    requisitarComSessao($this, $cookie, 'GET', '/api/sessao')->assertNoContent();
    expect($usuario->fresh()->totp_segredo)->toBe($cadastro->json('chave'));
});

it('exige confirmação do responsável antes de emitir recuperação assistida', function (): void {
    $segredo = TOTP::generate()->getSecret();
    $usuario = User::factory()->create(['totp_segredo' => $segredo]);
    $parametros = ['email' => $usuario->email, '--recuperacao' => true];
    $pergunta = 'A identidade foi conferida e a revogação do autenticador foi autorizada?';

    $this->artisan('segundo-fator:emitir', $parametros)->expectsConfirmation($pergunta, 'no')->assertFailed();
    expect($usuario->fresh()->totp_segredo)->toBe($segredo);

    $this->artisan('segundo-fator:emitir', $parametros)->expectsConfirmation($pergunta, 'yes')->assertSuccessful();
    $usuario->refresh();
    expect($usuario->totp_segredo)->toBeNull()
        ->and($usuario->ativacao_hash)->toHaveLength(64)
        ->and($usuario->segundo_fator_versao)->toBe(1);
});
