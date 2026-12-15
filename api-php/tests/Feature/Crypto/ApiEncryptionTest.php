<?php

declare(strict_types=1);

use App\Infrastructure\Crypto\CryptoKeyring;
use App\Infrastructure\Crypto\HybridCrypto;
use App\Models\User;

beforeEach(function (): void {
    [$this->keyringPath, $this->passphrases, $this->cryptoDirectory] = lotecheck_crypto_test_keyring();
    config()->set('crypto.keyring', $this->keyringPath);
    config()->set('crypto.passphrases', $this->passphrases);
    config()->set('crypto.required', false);
    $this->cipher = new HybridCrypto(new CryptoKeyring($this->keyringPath, $this->passphrases));
});

afterEach(function (): void {
    lotecheck_crypto_test_remover($this->cryptoDirectory);
});

it('disponibiliza somente as chaves públicas atuais', function (): void {
    $this->getJson('/api/crypto/public-keys')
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
    $context = 'request:POST:/api/login';
    $envelope = $this->cipher->encryptEcc(
        'ecc-json',
        json_encode(['email' => 'analista@example.test', 'password' => 'segredo123'], JSON_THROW_ON_ERROR),
        $context,
        'c2s',
    );

    $response = $this->call('POST', '/api/login', [], [], [], [
        'CONTENT_TYPE' => 'application/vnd.lotecheck.encrypted+json',
        'HTTP_X_LOTECHECK_ECC_PUBLIC' => $publicBase64,
    ], json_encode($envelope, JSON_THROW_ON_ERROR));

    $response->assertOk()->assertHeader('Content-Type', 'application/vnd.lotecheck.encrypted+json');
    $envelopeResposta = $response->json();
    $json = $this->cipher->decryptEcc('ecc-json', $envelopeResposta, 'response:POST:/api/login', 's2c', $recipient);
    $dados = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    expect($dados['id'])->toBe($usuario->id)
        ->and($dados['email'])->toBe('analista@example.test')
        ->and($response->getContent())->not->toContain('segredo123');
});

it('retorna 422 para envelope adulterado sem revelar detalhes criptográficos', function (): void {
    $envelope = $this->cipher->encryptEcc('ecc-json', '{"email":"a@example.test"}', 'request:POST:/api/login', 'c2s');
    $envelope['tag'] = str_repeat('A', 22);

    $this->call('POST', '/api/login', [], [], [], [
        'CONTENT_TYPE' => 'application/vnd.lotecheck.encrypted+json',
    ], json_encode($envelope, JSON_THROW_ON_ERROR))
        ->assertStatus(422)
        ->assertExactJson(['message' => 'Não foi possível validar o envelope criptográfico.']);
});

it('retorna 415 para plaintext quando a criptografia é obrigatória', function (): void {
    config()->set('crypto.required', true);
    $recipient = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
    $publicBase64 = HybridCrypto::publicKeyToBase64Url(openssl_pkey_get_details($recipient)['key']);

    $this->postJson('/api/login', ['email' => 'a@example.test'], ['X-LoteCheck-ECC-Public' => $publicBase64])
        ->assertStatus(415);
});
