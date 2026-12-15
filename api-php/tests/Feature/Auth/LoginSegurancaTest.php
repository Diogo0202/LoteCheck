<?php

declare(strict_types=1);

use App\Listeners\RegistrarEventoDeAutenticacao;
use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    $this->origemSpa = ['Origin' => 'http://localhost:3000', 'Referer' => 'http://localhost:3000/login'];
    config()->set('sanctum.stateful', ['localhost:3000']);
});

/**
 * Envia uma tentativa de login e devolve a resposta.
 *
 * @param  array<string, string>  $cabecalhos
 */
function tentarLogin(mixed $teste, string $email, string $senha, array $cabecalhos): TestResponse
{
    return $teste->postJson('/api/login', ['email' => $email, 'password' => $senha], $cabecalhos);
}

it('bloqueia a sexta tentativa errada da mesma conta e IP com 429 em JSON e Retry-After', function (): void {
    User::factory()->create(['email' => 'gestor@exemplo.test', 'password' => 'correta123']);

    foreach (range(1, 5) as $tentativa) {
        tentarLogin($this, 'gestor@exemplo.test', 'errada', $this->origemSpa)->assertStatus(422);
    }

    $resposta = tentarLogin($this, 'gestor@exemplo.test', 'errada', $this->origemSpa);

    $resposta->assertStatus(429)->assertJsonStructure(['message']);
    expect($resposta->json('message'))->toStartWith('Muitas tentativas de login.')
        ->and((int) $resposta->headers->get('Retry-After'))->toBeGreaterThan(0)->toBeLessThanOrEqual(60);
});

it('conta tentativas do mesmo e-mail sem diferenciar maiúsculas e espaços', function (): void {
    User::factory()->create(['email' => 'gestor@exemplo.test', 'password' => 'correta123']);
    $variacoes = ['gestor@exemplo.test', 'GESTOR@exemplo.test', 'Gestor@Exemplo.test', ' gestor@exemplo.test', 'gestor@EXEMPLO.test'];

    foreach ($variacoes as $email) {
        tentarLogin($this, $email, 'errada', $this->origemSpa);
    }

    tentarLogin($this, 'gestor@exemplo.test', 'correta123', $this->origemSpa)->assertStatus(429);
});

it('volta a aceitar o login correto depois de 61 segundos', function (): void {
    User::factory()->create(['email' => 'gestor@exemplo.test', 'password' => 'correta123']);

    foreach (range(1, 5) as $tentativa) {
        tentarLogin($this, 'gestor@exemplo.test', 'errada', $this->origemSpa);
    }
    tentarLogin($this, 'gestor@exemplo.test', 'correta123', $this->origemSpa)->assertStatus(429);

    $this->travel(61)->seconds();

    tentarLogin($this, 'gestor@exemplo.test', 'correta123', $this->origemSpa)
        ->assertOk()
        ->assertJsonPath('email', 'gestor@exemplo.test');
});

it('não bloqueia outra conta, nem a mesma conta, vinda de outro IP', function (): void {
    User::factory()->create(['email' => 'a@exemplo.test', 'password' => 'senha-da-a']);
    User::factory()->create(['email' => 'b@exemplo.test', 'password' => 'senha-da-b']);

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1']);
    foreach (range(1, 6) as $tentativa) {
        tentarLogin($this, 'a@exemplo.test', 'errada', $this->origemSpa);
    }
    tentarLogin($this, 'a@exemplo.test', 'senha-da-a', $this->origemSpa)->assertStatus(429);

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2']);
    tentarLogin($this, 'a@exemplo.test', 'errada', $this->origemSpa)->assertStatus(422);
    tentarLogin($this, 'b@exemplo.test', 'senha-da-b', $this->origemSpa)->assertOk();
});

it('limita a 20 tentativas por minuto por IP, mesmo com contas diferentes', function (): void {
    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.9']);

    foreach (range(1, 20) as $numero) {
        tentarLogin($this, "conta{$numero}@exemplo.test", 'errada', $this->origemSpa)->assertStatus(422);
    }

    tentarLogin($this, 'conta21@exemplo.test', 'errada', $this->origemSpa)->assertStatus(429);
});

it('registra os eventos de autenticação no canal seguranca sem a senha', function (): void {
    $arquivo = sys_get_temp_dir().'/lotecheck-seguranca-'.bin2hex(random_bytes(6)).'.log';
    config()->set('logging.channels.seguranca', ['driver' => 'single', 'path' => $arquivo, 'level' => 'info']);
    Log::forgetChannel('seguranca');

    User::factory()->create(['email' => 'gestor@exemplo.test', 'password' => 'Correta-Segredo-123']);
    $senhaErrada = 'Errada-Segredo-456';

    tentarLogin($this, 'GESTOR@exemplo.test', $senhaErrada, [...$this->origemSpa, 'User-Agent' => 'AgenteDeTeste/1.0'])->assertStatus(422);
    foreach (range(1, 5) as $tentativa) {
        tentarLogin($this, 'gestor@exemplo.test', $senhaErrada, $this->origemSpa);
    }
    $this->travel(61)->seconds();
    tentarLogin($this, 'gestor@exemplo.test', 'Correta-Segredo-123', $this->origemSpa)->assertOk();
    $this->postJson('/api/logout', [], $this->origemSpa)->assertNoContent();

    $conteudo = (string) file_get_contents($arquivo);
    @unlink($arquivo);

    expect($conteudo)
        ->toContain('auth.falha')
        ->toContain('auth.bloqueio')
        ->toContain('auth.login')
        ->toContain('auth.logout')
        ->toContain('gestor@exemplo.test')
        ->toContain('AgenteDeTeste/1.0')
        ->not->toContain('GESTOR@exemplo.test')
        ->not->toContain($senhaErrada)
        ->not->toContain('Correta-Segredo-123')
        ->not->toContain('password');
});

it('registra o listener de autenticação uma única vez por evento', function (): void {
    $brutos = app('events')->getRawListeners();

    foreach ([Failed::class, Login::class, Logout::class, Lockout::class] as $evento) {
        $registros = array_filter(
            $brutos[$evento] ?? [],
            static fn (mixed $listener): bool => is_string($listener) && str_starts_with($listener, RegistrarEventoDeAutenticacao::class.'@'),
        );

        expect($registros)->toHaveCount(1, "Listener duplicado ou ausente para {$evento}");
    }
});

it('rejeita POST stateful sem token CSRF com 419', function (): void {
    // O middleware de CSRF é dispensado quando o ambiente é "testing"; simula o ambiente real.
    $this->app['env'] = 'production';

    User::factory()->create(['email' => 'gestor@exemplo.test', 'password' => 'correta123']);

    tentarLogin($this, 'gestor@exemplo.test', 'correta123', $this->origemSpa)->assertStatus(419);
    $this->assertGuest('web');
});

it('invalida a sessão antiga depois do logout', function (): void {
    User::factory()->create(['email' => 'gestor@exemplo.test', 'password' => 'correta123']);
    $nomeCookie = (string) config('session.cookie');

    $login = tentarLogin($this, 'gestor@exemplo.test', 'correta123', $this->origemSpa)->assertOk();
    $cookie = collect($login->headers->getCookies())->first(fn ($c): bool => $c->getName() === $nomeCookie);
    expect($cookie)->not->toBeNull();

    $this->withUnencryptedCookie($nomeCookie, $cookie->getValue());
    $this->getJson('/api/me', $this->origemSpa)->assertOk()->assertJsonPath('email', 'gestor@exemplo.test');

    $this->postJson('/api/logout', [], $this->origemSpa)->assertNoContent();

    $this->app['auth']->forgetGuards();
    $this->getJson('/api/me', $this->origemSpa)->assertUnauthorized();
});
