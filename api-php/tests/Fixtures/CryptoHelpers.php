<?php

declare(strict_types=1);

function lotecheck_crypto_test_keyring(): array
{
    $diretorio = sys_get_temp_dir().'/lotecheck-crypto-'.bin2hex(random_bytes(8));
    mkdir($diretorio.'/private', 0700, true);
    mkdir($diretorio.'/public', 0700, true);

    $finalidades = [
        'rsa-xlsx' => [OPENSSL_KEYTYPE_RSA, 'rsa-xlsx-teste'],
        'ecc-json' => [OPENSSL_KEYTYPE_EC, 'ecc-json-teste'],
        'ecc-rest' => [OPENSSL_KEYTYPE_EC, 'ecc-rest-teste'],
    ];
    $purposes = [];
    $passphrases = [];

    foreach ($finalidades as $finalidade => [$tipo, $kid]) {
        $opcoes = $tipo === OPENSSL_KEYTYPE_RSA
            ? ['private_key_type' => $tipo, 'private_key_bits' => 3072]
            : ['private_key_type' => $tipo, 'curve_name' => 'prime256v1'];
        $chave = openssl_pkey_new($opcoes);
        $passphrase = 'senha-forte-'.$finalidade;
        openssl_pkey_export($chave, $privada, $passphrase);
        $detalhes = openssl_pkey_get_details($chave);
        file_put_contents($diretorio.'/private/'.$kid.'.pem', $privada);
        file_put_contents($diretorio.'/public/'.$kid.'.pem', $detalhes['key']);
        $purposes[$finalidade] = [
            'type' => $tipo === OPENSSL_KEYTYPE_RSA ? 'rsa' : 'ec',
            'current' => $kid,
            'keys' => [$kid => ['public' => 'public/'.$kid.'.pem', 'private' => 'private/'.$kid.'.pem']],
        ];
        $passphrases[$finalidade] = $passphrase;
    }

    $caminho = $diretorio.'/keyring.json';
    file_put_contents($caminho, json_encode(['version' => 1, 'purposes' => $purposes], JSON_THROW_ON_ERROR));

    return [$caminho, $passphrases, $diretorio];
}

function lotecheck_crypto_test_remover(string $diretorio): void
{
    foreach (['private', 'public'] as $subpasta) {
        foreach (glob($diretorio.'/'.$subpasta.'/*.pem') ?: [] as $arquivo) {
            unlink($arquivo);
        }
        rmdir($diretorio.'/'.$subpasta);
    }
    unlink($diretorio.'/keyring.json');
    rmdir($diretorio);
}
