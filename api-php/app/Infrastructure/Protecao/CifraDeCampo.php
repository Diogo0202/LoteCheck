<?php

declare(strict_types=1);

namespace App\Infrastructure\Protecao;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Encryption\Encrypter;

/**
 * Cifra de campo em repouso (AES-256-GCM) com chave própria, separada da APP_KEY, e índice
 * determinístico (HMAC-SHA256) que permite contar e agrupar valores sem guardá-los em claro.
 */
final class CifraDeCampo
{
    private const CIFRA = 'aes-256-gcm';

    private const BYTES_CHAVE = 32;

    private readonly Encrypter $encrypter;

    private readonly string $chaveHmac;

    public function __construct(
        #[\SensitiveParameter] ?string $campoKey,
        #[\SensitiveParameter] ?string $hmacKey,
    ) {
        $this->encrypter = new Encrypter(self::decodificar($campoKey, 'PROTECAO_CAMPO_KEY'), self::CIFRA);
        $this->chaveHmac = self::decodificar($hmacKey, 'PROTECAO_HMAC_KEY');
    }

    public function cifrar(string $valor): string
    {
        return $this->encrypter->encryptString($valor);
    }

    public function decifrar(string $cifrado): string
    {
        try {
            return $this->encrypter->decryptString($cifrado);
        } catch (DecryptException) {
            throw ProtecaoException::valorIlegivel();
        }
    }

    /**
     * Indica se o texto tem o formato do envelope da cifra (base64 de JSON com iv, value, mac e tag).
     * Não prova que a chave atual o abre: serve para migrar dados de forma idempotente sem cifrar duas vezes.
     */
    public function temFormatoCifrado(string $valor): bool
    {
        $json = base64_decode($valor, true);
        if ($json === false) {
            return false;
        }

        $envelope = json_decode($json, true);

        return is_array($envelope)
            && array_key_exists('iv', $envelope)
            && array_key_exists('value', $envelope)
            && array_key_exists('mac', $envelope)
            && array_key_exists('tag', $envelope);
    }

    /** HMAC-SHA256 em hexadecimal (64 caracteres) do valor sem espaços nas pontas. */
    public function indice(string $valor): string
    {
        return hash_hmac('sha256', trim($valor), $this->chaveHmac);
    }

    private static function decodificar(?string $chave, string $variavel): string
    {
        if ($chave === null || trim($chave) === '') {
            throw ProtecaoException::chaveAusente($variavel);
        }

        $base64 = str_starts_with($chave, 'base64:') ? substr($chave, 7) : $chave;
        $bytes = base64_decode($base64, true);
        if ($bytes === false || strlen($bytes) !== self::BYTES_CHAVE) {
            throw ProtecaoException::chaveInvalida($variavel);
        }

        return $bytes;
    }
}
