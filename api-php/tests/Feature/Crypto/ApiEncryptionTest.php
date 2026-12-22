<?php

declare(strict_types=1);

use App\Http\Controllers\CryptoPublicKeysController;
use App\Http\Middleware\EncryptApiTraffic;
use App\Infrastructure\Crypto\CryptoKeyring;
use App\Infrastructure\Crypto\HybridCrypto;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;

/*
 * O envelope criptográfico não está no caminho normal da API (decisão de 14/12/2026: HTTPS atende à
 * política de transporte). Estes testes registram o middleware em rotas exclusivas de teste para
 * manter a cobertura do código isolado.
 */
beforeEach(function (): void {
    [$this->keyringPath, $this->passphrases, $this->cryptoDirectory] = lotecheck_crypto_test_keyring();
    config()->set('crypto.keyring', $this->keyringPath);
    config()->set('crypto.passphrases', $this->passphrases);
    config()->set('crypto.required', false);
    $this->cipher = new HybridCrypto(new CryptoKeyring($this->keyringPath, $this->passphrases));

    Route::middleware(['api', EncryptApiTraffic::class])->group(function (): void {
        Route::get('/_teste/chaves', CryptoPublicKeysController::class)->name('crypto.public');

        Route::post('/_teste/envelope', function (Request $request) {
            $usuario = User::query()->where('email', (string) $request->input('email'))->first();
            if ($usuario === null || ! Hash::check((string) $request->input('password'), $usuario->password)) {
                return response()->json(['message' => 'E-mail ou senha inválidos.'], 422);
            }

            return response()->json(['id' => $usuario->id, 'email' => $usuario->email]);
        })->name('teste.envelope');
    });
});

afterEach(function (): void {
    lotecheck_crypto_test_remover($this->cryptoDirectory);
});

it('disponibiliza somente as chaves públicas atuais', function (): void {
    $this->getJson('/_teste/chaves')
        ->assertOk()
        ->assertJsonStructure(['rsa' => ['kid', 'suite', 'public_key'], 'ecc' => ['kid', 'suite', 'public_key']])
        ->assertJsonMissingPath('rsa.private_key')
        ->assertJsonMissingPath('ecc.private_key');
});

it('aceita login ECC e devolve a resposta cifrada para o destinatário', function (): void {
    $usuario = User::factory()->create(['email' => 'analista@example.test', 'password' => 'segredo123']);
    $recipient = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
    $publicPem = openssl_pkey_get_details($recipient)['key'];
    $publicBase64 = HybridCrypto::publicKeyToBase64Url($publicPem);
    $context = 'request:POST:/_teste/envelope';
    $envelope = $this->cipher->encryptEcc(
        'ecc-json',
        json_encode(['email' => 'analista@example.test', 'password' => 'segredo123'], JSON_THROW_ON_ERROR),
        $context,
        'c2s',
    );

    $response = $this->call('POST', '/_teste/envelope', [], [], [], [
        'CONTENT_TYPE' => 'application/vnd.lotecheck.encrypted+json',
        'HTTP_X_LOTECHECK_ECC_PUBLIC' => $publicBase64,
    ], json_encode($envelope, JSON_THROW_ON_ERROR));

    $response->assertOk()->assertHeader('Content-Type', 'application/vnd.lotecheck.encrypted+json');
    $envelopeResposta = $response->json();
    $json = $this->cipher->decryptEcc('ecc-json', $envelopeResposta, 'response:POST:/_teste/envelope', 's2c', $recipient);
    $dados = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    expect($dados['id'])->toBe($usuario->id)
        ->and($dados['email'])->toBe('analista@example.test')
        ->and($response->getContent())->not->toContain('segredo123');
});

it('retorna 422 para envelope adulterado sem revelar detalhes criptográficos', function (): void {
    $envelope = $this->cipher->encryptEcc('ecc-json', '{"email":"a@example.test"}', 'request:POST:/_teste/envelope', 'c2s');
    $envelope['tag'] = str_repeat('A', 22);

    $this->call('POST', '/_teste/envelope', [], [], [], [
        'CONTENT_TYPE' => 'application/vnd.lotecheck.encrypted+json',
    ], json_encode($envelope, JSON_THROW_ON_ERROR))
        ->assertStatus(422)
        ->assertExactJson(['message' => 'Não foi possível validar o envelope criptográfico.']);
});

it('retorna 415 para plaintext quando a criptografia é obrigatória', function (): void {
    config()->set('crypto.required', true);
    $recipient = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
    $publicBase64 = HybridCrypto::publicKeyToBase64Url(openssl_pkey_get_details($recipient)['key']);

    $this->postJson('/_teste/envelope', ['email' => 'a@example.test'], ['X-LoteCheck-ECC-Public' => $publicBase64])
        ->assertStatus(415);
});

it('não expõe a rota de chaves públicas do envelope no caminho normal da API', function (): void {
    $this->getJson('/api/crypto/public-keys')->assertNotFound();
});

it('responde JSON comum, sem envelope criptográfico, nas rotas normais da API', function (): void {
    $usuario = User::factory()->analista()->create();

    $resposta = $this->actingAs($usuario)->getJson('/api/me');

    $resposta->assertOk()->assertJsonPath('id', $usuario->id);
    expect((string) $resposta->headers->get('Content-Type'))
        ->toContain('application/json')
        ->not->toContain('application/vnd.lotecheck.encrypted+json');
});

it('ignora o cabeçalho de destinatário nas rotas normais da API', function (): void {
    $usuario = User::factory()->analista()->create();
    $recipient = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
    $publicBase64 = HybridCrypto::publicKeyToBase64Url(openssl_pkey_get_details($recipient)['key']);

    $resposta = $this->actingAs($usuario)->getJson('/api/me', ['X-LoteCheck-ECC-Public' => $publicBase64]);

    $resposta->assertOk()->assertJsonPath('id', $usuario->id);
    expect((string) $resposta->headers->get('Content-Type'))->not->toContain('application/vnd.lotecheck.encrypted+json');
});
