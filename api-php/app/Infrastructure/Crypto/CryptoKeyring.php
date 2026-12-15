<?php

declare(strict_types=1);

namespace App\Infrastructure\Crypto;

use OpenSSLAsymmetricKey;

final readonly class CryptoKeyring
{
    /** @var array<string, mixed> */
    private array $data;

    /** @param array<string, string|null> $passphrases */
    public function __construct(private string $path, private array $passphrases)
    {
        $conteudo = @file_get_contents($path);
        if ($conteudo === false) {
            throw new CryptoException('O chaveiro criptográfico não está disponível.');
        }

        try {
            $data = json_decode($conteudo, true, flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new CryptoException('O chaveiro criptográfico é inválido.');
        }

        if (! is_array($data) || ($data['version'] ?? null) !== 1 || ! is_array($data['purposes'] ?? null)) {
            throw new CryptoException('O chaveiro criptográfico é inválido.');
        }

        $this->data = $data;
    }

    /** @return array{kid: string, pem: string, type: string} */
    public function publicKey(string $purpose, ?string $kid = null): array
    {
        [$resolvedKid, $key] = $this->key($purpose, $kid);

        return [
            'kid' => $resolvedKid,
            'pem' => $this->readKey($key['public']),
            'type' => $key['type'],
        ];
    }

    /** @return array{path: string, passphrase: string, type: string} */
    public function privateKeyFile(string $purpose, string $kid): array
    {
        [, $key] = $this->key($purpose, $kid);
        $passphrase = $this->passphrases[$purpose] ?? null;
        if (! is_string($passphrase) || strlen($passphrase) < 16) {
            throw new CryptoException('A credencial do chaveiro não está configurada.');
        }

        return [
            'path' => $this->keyPath($key['private']),
            'passphrase' => $passphrase,
            'type' => $key['type'],
        ];
    }

    public function privateKey(string $purpose, string $kid): OpenSSLAsymmetricKey
    {
        $file = $this->privateKeyFile($purpose, $kid);
        $private = @openssl_pkey_get_private((string) file_get_contents($file['path']), $file['passphrase']);
        if (! $private instanceof OpenSSLAsymmetricKey) {
            throw new CryptoException('Não foi possível abrir a chave privada.');
        }

        return $private;
    }

    /** @return array{0: string, 1: array{type: string, public: string, private: string}} */
    private function key(string $purpose, ?string $kid): array
    {
        $entry = $this->data['purposes'][$purpose] ?? null;
        if (! is_array($entry) || ! is_string($entry['current'] ?? null) || ! is_array($entry['keys'] ?? null)) {
            throw new CryptoException('Finalidade criptográfica não configurada.');
        }

        $resolvedKid = $kid ?? $entry['current'];
        $key = $entry['keys'][$resolvedKid] ?? null;
        $type = $key['type'] ?? $entry['type'] ?? null;
        if (! is_array($key) || ! in_array($type, ['rsa', 'ec'], true)
            || ! is_string($key['public'] ?? null) || ! is_string($key['private'] ?? null)) {
            throw CryptoException::invalidEnvelope();
        }

        return [$resolvedKid, ['type' => $type, 'public' => $key['public'], 'private' => $key['private']]];
    }

    private function readKey(string $relativePath): string
    {
        $conteudo = @file_get_contents($this->keyPath($relativePath));
        if ($conteudo === false) {
            throw new CryptoException('A chave pública não está disponível.');
        }

        return $conteudo;
    }

    private function keyPath(string $relativePath): string
    {
        $base = realpath(dirname($this->path));
        $path = realpath($base.'/'.$relativePath);
        if ($base === false || $path === false || ! str_starts_with($path, $base.DIRECTORY_SEPARATOR)) {
            throw new CryptoException('O caminho da chave é inválido.');
        }

        return $path;
    }
}
