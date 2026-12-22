<?php

declare(strict_types=1);

use App\Domain\Exceptions\ValorInvalidoException;
use App\Domain\Lote\CodigoChamado;
use App\Domain\Lote\Intervalo;

it('normaliza o código do chamado com trim', function () {
    expect(CodigoChamado::de('  ABC-123 ')->valor())->toBe('ABC-123');
});

it('rejeita código vazio ou maior que 60', function (string $valor) {
    CodigoChamado::de($valor);
})->with(['vazio' => [''], 'espacos' => ['   '], 'longo' => [str_repeat('a', 61)]])
    ->throws(ValorInvalidoException::class);

it('aceita código com exatamente 60 caracteres', function () {
    expect(CodigoChamado::de(str_repeat('a', 60))->valor())->toHaveLength(60);
});

it('compara códigos com equals', function () {
    expect(CodigoChamado::de('X1')->equals(CodigoChamado::de(' X1 ')))->toBeTrue()
        ->and(CodigoChamado::de('X1')->equals(CodigoChamado::de('X2')))->toBeFalse();
});

it('normaliza HH:MM e HH:MM:SS para HH:MM:SS', function () {
    $i = Intervalo::de('08:00', '09:30:15');

    expect($i->inicio())->toBe('08:00:00')
        ->and($i->fim())->toBe('09:30:15')
        ->and($i->duracaoMinutos())->toBe(90);
});

it('calcula duração inteira em minutos', function () {
    expect(Intervalo::de('08:00:00', '08:04:59')->duracaoMinutos())->toBe(4);
});

it('marca menor que cinco minutos', function (string $fim, bool $esperado) {
    expect(Intervalo::de('10:00', $fim)->menorQueCincoMinutos())->toBe($esperado);
})->with([['10:04', true], ['10:05', false], ['10:00', true], ['11:00', false]]);

it('aceita fim igual ao início', function () {
    expect(Intervalo::de('10:00', '10:00')->duracaoMinutos())->toBe(0);
});

it('rejeita fim anterior ao início', function () {
    Intervalo::de('10:00', '09:59');
})->throws(ValorInvalidoException::class);

it('rejeita formatos de hora inválidos', function (string $hora) {
    Intervalo::de($hora, '23:59');
})->with(['25:00', '10:60', '1000', 'abc', '', '10:00:60', '9:00'])
    ->throws(ValorInvalidoException::class);
