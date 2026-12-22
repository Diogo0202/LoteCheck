<?php

declare(strict_types=1);

return [
    'keyring' => env('CRYPTO_KEYRING_PATH', dirname(base_path()).'/crypto/keyring.json'),
    'required' => env('CRYPTO_API_REQUIRED', false),
    'max_plaintext_bytes' => (int) env('CRYPTO_MAX_PLAINTEXT_BYTES', 16777216),
    'passphrases' => [
        'rsa-xlsx' => env('CRYPTO_RSA_XLSX_PASSPHRASE'),
        'ecc-json' => env('CRYPTO_ECC_JSON_PASSPHRASE'),
        'ecc-rest' => env('CRYPTO_ECC_REST_PASSPHRASE'),
        'ecc-backup' => env('CRYPTO_ECC_BACKUP_PASSPHRASE'),
    ],
    'lookup_key' => env('CRYPTO_LOOKUP_HMAC_KEY'),
];
