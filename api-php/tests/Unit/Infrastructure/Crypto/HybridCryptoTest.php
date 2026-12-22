<?php

declare(strict_types=1);

use App\Infrastructure\Crypto\CryptoException;
use App\Infrastructure\Crypto\CryptoKeyring;
use App\Infrastructure\Crypto\HybridCrypto;

/* Helpers lotecheck_crypto_test_* vêm de tests/Fixtures/CryptoHelpers.php (carregado em tests/Pest.php). */

beforeEach(function (): void {
    [$this->keyringPath, $this->passphrases, $this->cryptoDirectory] = lotecheck_crypto_test_keyring();
    $this->cipher = new HybridCrypto(new CryptoKeyring($this->keyringPath, $this->passphrases));
});

afterEach(function (): void {
    lotecheck_crypto_test_remover($this->cryptoDirectory);
});

it('recupera uma planilha binária cifrada com RSA-OAEP-256 e AES-256-GCM', function (): void {
    $conteudo = random_bytes(4096).'Matrícula 123 · pausa não batida';

    $envelope = $this->cipher->encryptRsa('rsa-xlsx', $conteudo, 'request:POST:/api/lotes', 'c2s');
    $decifrado = $this->cipher->decryptRsa('rsa-xlsx', $envelope, 'request:POST:/api/lotes', 'c2s');

    expect($envelope['suite'])->toBe('RSA-OAEP-256-A256GCM')
        ->and($envelope['ciphertext'])->not->toContain('Matrícula')
        ->and($decifrado)->toBe($conteudo);
});

it('rejeita qualquer alteração no ciphertext RSA', function (): void {
    $envelope = $this->cipher->encryptRsa('rsa-xlsx', 'dados sigilosos', 'request:POST:/api/lotes', 'c2s');
    $bytes = base64_decode(strtr($envelope['ciphertext'], '-_', '+/'), true);
    $bytes[0] = $bytes[0] ^ "\x01";
    $envelope['ciphertext'] = rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');

    $this->cipher->decryptRsa('rsa-xlsx', $envelope, 'request:POST:/api/lotes', 'c2s');
})->throws(CryptoException::class);

it('recupera JSON cifrado com ECDH P-256, HKDF e AES-256-GCM', function (): void {
    $conteudo = json_encode(['email' => 'analista@example.test', 'observacao' => 'Ação de auditoria'], JSON_THROW_ON_ERROR);

    $envelope = $this->cipher->encryptEcc('ecc-json', $conteudo, 'request:POST:/api/login', 'c2s');
    $decifrado = $this->cipher->decryptEcc('ecc-json', $envelope, 'request:POST:/api/login', 'c2s');

    expect($envelope['suite'])->toBe('ECDH-P256-HKDF-SHA256-A256GCM')
        ->and($decifrado)->toBe($conteudo);
});

it('vincula a cifra ECC ao contexto e à direção', function (): void {
    $envelope = $this->cipher->encryptEcc('ecc-json', 'segredo', 'request:POST:/api/login', 'c2s');

    $this->cipher->decryptEcc('ecc-json', $envelope, 'request:POST:/api/login', 's2c');
})->throws(CryptoException::class);

it('impede a troca de um campo cifrado entre registros', function (): void {
    $envelope = $this->cipher->encryptEcc('ecc-rest', '123456', 'rest:itens_chamado:41:matricula', 'rest');

    $this->cipher->decryptEcc('ecc-rest', $envelope, 'rest:itens_chamado:42:matricula', 'rest');
})->throws(CryptoException::class);

it('gera envelopes diferentes para o mesmo conteúdo', function (): void {
    $primeiro = $this->cipher->encryptEcc('ecc-rest', 'mesmo texto', 'rest:itens_chamado:41:matricula', 'rest');
    $segundo = $this->cipher->encryptEcc('ecc-rest', 'mesmo texto', 'rest:itens_chamado:41:matricula', 'rest');

    expect($primeiro['ciphertext'])->not->toBe($segundo['ciphertext'])
        ->and($primeiro['iv'])->not->toBe($segundo['iv'])
        ->and($primeiro['epk'])->not->toBe($segundo['epk']);
});
