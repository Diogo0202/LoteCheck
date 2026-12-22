<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Proteção de campos em repouso
|--------------------------------------------------------------------------
|
| Chaves independentes da APP_KEY, ambas no formato "base64:..." com 32 bytes:
| - campo_key: AES-256-GCM, cifra o valor (matrícula do colaborador);
| - hmac_key: HMAC-SHA256, gera o índice determinístico usado em contagens.
|
*/
return [
    'campo_key' => env('PROTECAO_CAMPO_KEY'),
    'hmac_key' => env('PROTECAO_HMAC_KEY'),
];
