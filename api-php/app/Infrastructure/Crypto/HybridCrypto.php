<?php

declare(strict_types=1);

namespace App\Infrastructure\Crypto;

use OpenSSLAsymmetricKey;
use Symfony\Component\Process\Process;
use Throwable;

final readonly class HybridCrypto
{
    public const RSA_SUITE = 'RSA-OAEP-256-A256GCM';

    public const ECC_SUITE = 'ECDH-P256-HKDF-SHA256-A256GCM';

    public function __construct(private CryptoKeyring $keys, private int $maxPlaintextBytes = 16777216) {}

    /** @return array<string, int|string> */
    public function encryptRsa(
        string $purpose,
        string $plaintext,
        string $context,
        string $direction,
        ?string $recipientPublicKey = null,
        ?string $recipientKid = null,
    ): array {
        $this->validatePayload($plaintext, $context, $direction);
        $recipient = $recipientPublicKey === null
            ? $this->keys->publicKey($purpose, $recipientKid)
            : ['kid' => $recipientKid ?? self::publicKeyFingerprint($recipientPublicKey), 'pem' => $recipientPublicKey, 'type' => 'rsa'];
        $this->validatePublicKey($recipient['pem'], 'rsa');

        $key = random_bytes(32);
        $rid = random_bytes(16);
        $iv = random_bytes(12);
        $wrapped = $this->rsaProcess(true, $key, $recipient['pem']);
        $aad = $this->aad(self::RSA_SUITE, $recipient['kid'], $rid, $context, $direction, $wrapped);
        $ciphertext = openssl_encrypt($plaintext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, $aad, 16);
        if ($ciphertext === false) {
            throw new CryptoException('Não foi possível cifrar o conteúdo.');
        }

        return $this->envelope(self::RSA_SUITE, $recipient['kid'], $rid, $iv, $ciphertext, $tag, ['wrapped_key' => $wrapped]);
    }

    /** @param array<string, mixed> $envelope */
    public function decryptRsa(string $purpose, array $envelope, string $context, string $direction): string
    {
        try {
            $this->validateContext($context, $direction);
            $parts = $this->decodeEnvelope($envelope, self::RSA_SUITE, ['wrapped_key']);
            $kid = $parts['kid'];
            $key = $this->keys->privateKeyFile($purpose, $kid);
            if ($key['type'] !== 'rsa') {
                throw CryptoException::invalidEnvelope();
            }
            $aes = $this->rsaProcess(false, $parts['wrapped_key'], null, $key['path'], $key['passphrase']);
            if (strlen($aes) !== 32) {
                throw CryptoException::invalidEnvelope();
            }
            $aad = $this->aad(self::RSA_SUITE, $kid, $parts['rid'], $context, $direction, $parts['wrapped_key']);

            return $this->decryptAes($parts, $aes, $aad);
        } catch (CryptoException $e) {
            throw $e;
        } catch (Throwable) {
            throw CryptoException::invalidEnvelope();
        }
    }

    /** @return array<string, int|string> */
    public function encryptEcc(
        string $purpose,
        string $plaintext,
        string $context,
        string $direction,
        ?string $recipientPublicKey = null,
        ?string $recipientKid = null,
    ): array {
        $this->validatePayload($plaintext, $context, $direction);
        $recipient = $recipientPublicKey === null
            ? $this->keys->publicKey($purpose, $recipientKid)
            : ['kid' => $recipientKid ?? self::publicKeyFingerprint($recipientPublicKey), 'pem' => $recipientPublicKey, 'type' => 'ec'];
        $public = $this->validatePublicKey($recipient['pem'], 'ec');
        $ephemeral = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        if (! $ephemeral instanceof OpenSSLAsymmetricKey) {
            throw new CryptoException('Não foi possível gerar a chave efêmera.');
        }
        $details = openssl_pkey_get_details($ephemeral);
        if ($details === false || ! is_string($details['key'] ?? null)) {
            throw new CryptoException('Não foi possível ler a chave efêmera.');
        }
        $epk = $this->pemToDer($details['key']);
        $shared = openssl_pkey_derive($public, $ephemeral, 32);
        if ($shared === false) {
            throw new CryptoException('Não foi possível derivar a chave.');
        }

        $rid = random_bytes(16);
        $salt = random_bytes(16);
        $iv = random_bytes(12);
        $key = $this->deriveKey($shared, $recipient['kid'], $rid, $salt, $context, $direction, $epk);
        $aad = $this->aad(self::ECC_SUITE, $recipient['kid'], $rid, $context, $direction, $epk, $salt);
        $ciphertext = openssl_encrypt($plaintext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, $aad, 16);
        if ($ciphertext === false) {
            throw new CryptoException('Não foi possível cifrar o conteúdo.');
        }

        return $this->envelope(self::ECC_SUITE, $recipient['kid'], $rid, $iv, $ciphertext, $tag, ['salt' => $salt, 'epk' => $epk]);
    }

    /**
     * @param  array<string, mixed>  $envelope
     * @param  OpenSSLAsymmetricKey|null  $recipientPrivateKey  Chave privada do destinatário; quando ausente,
     *                                                          usa a chave da finalidade no chaveiro.
     */
    public function decryptEcc(
        string $purpose,
        array $envelope,
        string $context,
        string $direction,
        ?OpenSSLAsymmetricKey $recipientPrivateKey = null,
    ): string {
        try {
            $this->validateContext($context, $direction);
            $parts = $this->decodeEnvelope($envelope, self::ECC_SUITE, ['salt', 'epk']);
            $kid = $parts['kid'];
            $private = $recipientPrivateKey ?? $this->keys->privateKey($purpose, $kid);
            $details = openssl_pkey_get_details($private);
            if (($details['type'] ?? null) !== OPENSSL_KEYTYPE_EC || ($details['ec']['curve_name'] ?? null) !== 'prime256v1') {
                throw CryptoException::invalidEnvelope();
            }
            $public = $this->validatePublicKey($this->derToPem($parts['epk']), 'ec');
            $shared = openssl_pkey_derive($public, $private, 32);
            if ($shared === false) {
                throw CryptoException::invalidEnvelope();
            }
            $key = $this->deriveKey($shared, $kid, $parts['rid'], $parts['salt'], $context, $direction, $parts['epk']);
            $aad = $this->aad(self::ECC_SUITE, $kid, $parts['rid'], $context, $direction, $parts['epk'], $parts['salt']);

            return $this->decryptAes($parts, $key, $aad);
        } catch (CryptoException $e) {
            throw $e;
        } catch (Throwable) {
            throw CryptoException::invalidEnvelope();
        }
    }

    public static function publicKeyFingerprint(string $publicKey): string
    {
        $der = self::pemToDerStatic($publicKey);

        return self::base64UrlEncode(hash('sha256', $der, true));
    }

    /** Codifica o DER da chave pública (SPKI) em base64url, sem preenchimento. */
    public static function publicKeyToBase64Url(string $publicKeyPem): string
    {
        return self::base64UrlEncode(self::pemToDerStatic($publicKeyPem));
    }

    /** Reconstrói o PEM da chave pública a partir do DER (SPKI) em base64url. */
    public static function publicKeyFromBase64Url(string $encoded): string
    {
        $der = self::base64UrlDecode($encoded);
        if (strlen($der) < 64 || strlen($der) > 1024) {
            throw CryptoException::invalidEnvelope();
        }

        return "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END PUBLIC KEY-----\n";
    }

    /** @param array<string, string> $parts */
    private function decryptAes(array $parts, string $key, string $aad): string
    {
        $plaintext = openssl_decrypt($parts['ciphertext'], 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $parts['iv'], $parts['tag'], $aad);
        if ($plaintext === false || strlen($plaintext) > $this->maxPlaintextBytes) {
            throw CryptoException::invalidEnvelope();
        }

        return $plaintext;
    }

    private function deriveKey(string $shared, string $kid, string $rid, string $salt, string $context, string $direction, string $epk): string
    {
        $info = $this->packValues(['lotecheck/v1', $kid, $rid, $context, $direction, hash('sha256', $epk, true)]);

        return hash_hkdf('sha256', $shared, 32, $info, $salt);
    }

    /**
     * @param  array<string, string>  $extra
     * @return array<string, int|string>
     */
    private function envelope(string $suite, string $kid, string $rid, string $iv, string $ciphertext, string $tag, array $extra): array
    {
        $envelope = [
            'v' => 1,
            'suite' => $suite,
            'kid' => $kid,
            'rid' => self::base64UrlEncode($rid),
            'iv' => self::base64UrlEncode($iv),
            'ciphertext' => self::base64UrlEncode($ciphertext),
            'tag' => self::base64UrlEncode($tag),
        ];
        foreach ($extra as $name => $value) {
            $envelope[$name] = self::base64UrlEncode($value);
        }

        return $envelope;
    }

    /**
     * Valida o envelope e devolve os campos decodificados: kid, rid, iv, ciphertext, tag e os extras exigidos.
     *
     * @param  array<string, mixed>  $envelope
     * @param  list<string>  $extra
     * @return array<string, string>
     */
    private function decodeEnvelope(array $envelope, string $suite, array $extra): array
    {
        $required = ['v', 'suite', 'kid', 'rid', 'iv', 'ciphertext', 'tag', ...$extra];
        sort($required);
        $actual = array_keys($envelope);
        sort($actual);
        if ($actual !== $required || ($envelope['v'] ?? null) !== 1 || ($envelope['suite'] ?? null) !== $suite) {
            throw CryptoException::invalidEnvelope();
        }
        if (! is_string($envelope['kid']) || ! preg_match('/^[A-Za-z0-9._:-]{1,128}$/', $envelope['kid'])) {
            throw CryptoException::invalidEnvelope();
        }
        if (strlen((string) $envelope['ciphertext']) > ($this->maxPlaintextBytes * 2) + 16) {
            throw CryptoException::invalidEnvelope();
        }

        $decoded = ['kid' => $envelope['kid']];
        foreach (['rid', 'iv', 'ciphertext', 'tag', ...$extra] as $field) {
            if (! is_string($envelope[$field])) {
                throw CryptoException::invalidEnvelope();
            }
            $decoded[$field] = self::base64UrlDecode($envelope[$field]);
        }
        if (strlen($decoded['rid']) !== 16 || strlen($decoded['iv']) !== 12 || strlen($decoded['tag']) !== 16) {
            throw CryptoException::invalidEnvelope();
        }
        if (isset($decoded['salt']) && strlen($decoded['salt']) !== 16) {
            throw CryptoException::invalidEnvelope();
        }
        if (isset($decoded['epk']) && (strlen($decoded['epk']) < 64 || strlen($decoded['epk']) > 256)) {
            throw CryptoException::invalidEnvelope();
        }
        if (isset($decoded['wrapped_key']) && (strlen($decoded['wrapped_key']) < 256 || strlen($decoded['wrapped_key']) > 1024)) {
            throw CryptoException::invalidEnvelope();
        }

        return $decoded;
    }

    private function aad(string $suite, string $kid, string $rid, string $context, string $direction, string $artifact, string $salt = ''): string
    {
        return $this->packValues(['lotecheck/v1', $suite, $kid, $rid, $context, $direction, hash('sha256', $artifact, true), $salt]);
    }

    /** @param list<string> $values */
    private function packValues(array $values): string
    {
        return implode('', array_map(static fn (string $value): string => pack('N', strlen($value)).$value, $values));
    }

    private function rsaProcess(bool $encrypt, string $input, ?string $publicPem, ?string $privatePath = null, ?string $passphrase = null): string
    {
        $temporary = null;
        try {
            if ($encrypt) {
                $temporary = tempnam(sys_get_temp_dir(), 'lotecheck-rsa-');
                if ($temporary === false || file_put_contents($temporary, $publicPem) === false) {
                    throw new CryptoException('Não foi possível preparar a chave RSA.');
                }
                chmod($temporary, 0600);
            }
            $command = ['openssl', 'pkeyutl', $encrypt ? '-encrypt' : '-decrypt'];
            if ($encrypt) {
                array_push($command, '-pubin', '-inkey', $temporary);
            } else {
                array_push($command, '-inkey', $privatePath, '-passin', 'env:LOTECHECK_RSA_PASSPHRASE');
            }
            array_push($command, '-pkeyopt', 'rsa_padding_mode:oaep', '-pkeyopt', 'rsa_oaep_md:sha256', '-pkeyopt', 'rsa_mgf1_md:sha256');
            $process = new Process($command, null, ['LOTECHECK_RSA_PASSPHRASE' => $passphrase ?? ''], $input);
            $process->setTimeout(15);
            $process->run();
            if (! $process->isSuccessful()) {
                throw new CryptoException('Não foi possível processar a chave RSA.');
            }

            return $process->getOutput();
        } finally {
            if (is_string($temporary) && is_file($temporary)) {
                unlink($temporary);
            }
        }
    }

    private function validatePublicKey(string $pem, string $type): OpenSSLAsymmetricKey
    {
        $key = openssl_pkey_get_public($pem);
        if (! $key instanceof OpenSSLAsymmetricKey) {
            throw CryptoException::invalidEnvelope();
        }
        $details = openssl_pkey_get_details($key);
        if ($type === 'rsa' && (($details['type'] ?? null) !== OPENSSL_KEYTYPE_RSA || ($details['bits'] ?? 0) < 3072)) {
            throw CryptoException::invalidEnvelope();
        }
        if ($type === 'ec' && (($details['type'] ?? null) !== OPENSSL_KEYTYPE_EC || ($details['ec']['curve_name'] ?? null) !== 'prime256v1')) {
            throw CryptoException::invalidEnvelope();
        }

        return $key;
    }

    private function validatePayload(string $plaintext, string $context, string $direction): void
    {
        if (strlen($plaintext) > $this->maxPlaintextBytes) {
            throw new CryptoException('O conteúdo excede o limite criptográfico.');
        }
        $this->validateContext($context, $direction);
    }

    private function validateContext(string $context, string $direction): void
    {
        if (! preg_match('/^[A-Za-z0-9._\/:?-]{1,240}$/', $context) || ! in_array($direction, ['c2s', 's2c', 'rest', 'file'], true)) {
            throw CryptoException::invalidEnvelope();
        }
    }

    private function pemToDer(string $pem): string
    {
        return self::pemToDerStatic($pem);
    }

    private static function pemToDerStatic(string $pem): string
    {
        $encoded = preg_replace('/-----BEGIN [^-]+-----|-----END [^-]+-----|\s+/', '', $pem);
        $der = $encoded === null ? false : base64_decode($encoded, true);
        if ($der === false || $der === '') {
            throw CryptoException::invalidEnvelope();
        }

        return $der;
    }

    private function derToPem(string $der): string
    {
        return "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END PUBLIC KEY-----\n";
    }

    public static function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private static function base64UrlDecode(string $value): string
    {
        if (! preg_match('/^[A-Za-z0-9_-]*$/', $value) || strlen($value) % 4 === 1) {
            throw CryptoException::invalidEnvelope();
        }
        $decoded = base64_decode(strtr($value, '-_', '+/'), true);
        if ($decoded === false || self::base64UrlEncode($decoded) !== $value) {
            throw CryptoException::invalidEnvelope();
        }

        return $decoded;
    }
}
