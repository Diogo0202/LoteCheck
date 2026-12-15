<?php

declare(strict_types=1);

use App\Infrastructure\Protecao\CifraDeCampo;
use App\Infrastructure\Protecao\ProtecaoException;

function chaveDeTeste(string $semente): string
{
    return 'base64:'.base64_encode(hash('sha256', $semente, true));
}

function cifraDeTeste(): CifraDeCampo
{
    return new CifraDeCampo(chaveDeTeste('campo'), chaveDeTeste('hmac'));
}

it('cifra e decifra preservando o valor', function (): void {
    $cifra = cifraDeTeste();
    $cifrado = $cifra->cifrar('001234');

    expect($cifrado)->not->toContain('001234')
        ->and($cifra->decifrar($cifrado))->toBe('001234');
});

it('gera textos diferentes a cada cifra do mesmo valor', function (): void {
    $cifra = cifraDeTeste();

    expect($cifra->cifrar('001234'))->not->toBe($cifra->cifrar('001234'));
});

it('gera índice determinístico de 64 caracteres, sem espaços nas pontas e distinto por valor', function (): void {
    $cifra = cifraDeTeste();

    expect($cifra->indice('001234'))->toBe($cifra->indice('001234'))
        ->and($cifra->indice(' 001234 '))->toBe($cifra->indice('001234'))
        ->and($cifra->indice('001234'))->toMatch('/^[0-9a-f]{64}$/')
        ->and($cifra->indice('001234'))->not->toBe($cifra->indice('001235'))
        ->and($cifra->indice('001234'))->not->toBe((new CifraDeCampo(chaveDeTeste('campo'), chaveDeTeste('outra')))->indice('001234'));
});

it('recusa decifrar valor adulterado ou de outra chave', function (): void {
    $cifrado = cifraDeTeste()->cifrar('001234');
    $outra = new CifraDeCampo(chaveDeTeste('outra'), chaveDeTeste('hmac'));

    expect(fn () => $outra->decifrar($cifrado))->toThrow(ProtecaoException::class)
        ->and(fn () => cifraDeTeste()->decifrar('001234'))->toThrow(ProtecaoException::class);
});

it('reconhece o formato do envelope cifrado', function (): void {
    $cifra = cifraDeTeste();

    expect($cifra->temFormatoCifrado($cifra->cifrar('1')))->toBeTrue()
        ->and($cifra->temFormatoCifrado('001234'))->toBeFalse()
        ->and($cifra->temFormatoCifrado('e30='))->toBeFalse();
});

it('falha cedo com chave ausente ou inválida', function (?string $campo, ?string $hmac, string $mensagem): void {
    expect(fn () => new CifraDeCampo($campo, $hmac))->toThrow(ProtecaoException::class, $mensagem);
})->with([
    'campo ausente' => [null, 'base64:'.'AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=', 'PROTECAO_CAMPO_KEY'],
    'hmac vazio' => ['base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=', '', 'PROTECAO_HMAC_KEY'],
    'campo curto' => ['base64:AAAA', 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=', 'PROTECAO_CAMPO_KEY'],
    'hmac não base64' => ['base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=', 'base64:%%%', 'PROTECAO_HMAC_KEY'],
]);
