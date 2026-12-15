<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Infrastructure\Crypto\CryptoKeyring;
use App\Infrastructure\Crypto\HybridCrypto;
use Illuminate\Http\JsonResponse;

final readonly class CryptoPublicKeysController
{
    public function __construct(private CryptoKeyring $keys) {}

    public function __invoke(): JsonResponse
    {
        $rsa = $this->keys->publicKey('rsa-xlsx');
        $ecc = $this->keys->publicKey('ecc-json');

        return response()->json([
            'rsa' => [
                'kid' => $rsa['kid'],
                'suite' => HybridCrypto::RSA_SUITE,
                'public_key' => HybridCrypto::publicKeyToBase64Url($rsa['pem']),
            ],
            'ecc' => [
                'kid' => $ecc['kid'],
                'suite' => HybridCrypto::ECC_SUITE,
                'public_key' => HybridCrypto::publicKeyToBase64Url($ecc['pem']),
            ],
        ], 200, ['Cache-Control' => 'public, max-age=300']);
    }
}
