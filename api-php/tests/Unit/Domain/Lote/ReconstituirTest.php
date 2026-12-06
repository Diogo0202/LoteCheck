<?php

declare(strict_types=1);

use App\Domain\Exceptions\ValorInvalidoException;
use App\Domain\Lote\CodigoChamado;
use App\Domain\Lote\Intervalo;
use App\Domain\Lote\ItemChamado;
use App\Domain\Lote\LoteChamado;

function reconstituirItem(bool $realizado = true, ?int $motivo = null, ?string $obs = null, int $versao = 1): ItemChamado
{
    return ItemChamado::reconstituir(
        15,
        2,
        '777',
        'C1',
        new DateTimeImmutable('2025-03-10'),
        Intervalo::de('08:00', '08:10'),
        3,
        'aj',
        $realizado,
        $motivo,
        $obs,
        $versao,
    );
}

it('reconstitui item realizado preservando todos os campos', function () {
    $i = reconstituirItem(true, null, null, 4);

    expect($i->id)->toBe(15)
        ->and($i->linhaPlanilha)->toBe(2)
        ->and($i->matricula)->toBe('777')
        ->and($i->celula)->toBe('C1')
        ->and($i->atividadeId)->toBe(3)
        ->and($i->motivoAjuste)->toBe('aj')
        ->and($i->realizado)->toBeTrue()
        ->and($i->versao)->toBe(4);
});

it('reconstitui item recusado com motivo e observação', function () {
    $i = reconstituirItem(false, 9, 'obs', 2);

    expect($i->realizado)->toBeFalse()->and($i->motivoRecusaId)->toBe(9)->and($i->observacao)->toBe('obs');
});

it('reconstitui item recusado sem observação', function () {
    expect(reconstituirItem(false, 9, null, 2)->observacao)->toBeNull();
});

it('rejeita versão menor que 1 na reconstituição', function () {
    reconstituirItem(true, null, null, 0);
})->throws(ValorInvalidoException::class);

it('rejeita recusado sem motivo na reconstituição', function () {
    reconstituirItem(false, null, 'x', 2);
})->throws(ValorInvalidoException::class);

it('rejeita realizado com motivo na reconstituição', function () {
    reconstituirItem(true, 3, null, 1);
})->throws(ValorInvalidoException::class);

it('rejeita realizado com observação na reconstituição', function () {
    reconstituirItem(true, null, 'x', 1);
})->throws(ValorInvalidoException::class);

it('item reconstituído continua evoluindo versão a partir da atual', function () {
    expect(reconstituirItem(true, null, null, 5)->recusar(1)->versao)->toBe(6);
});

it('reconstitui lote com id e itens', function () {
    $item = reconstituirItem();
    $data = new DateTimeImmutable('2025-03-10T09:00:00-03:00');
    $lote = LoteChamado::reconstituir(30, CodigoChamado::de('L9'), 4, $data, 6, [$item]);

    expect($lote->id)->toBe(30)
        ->and($lote->codigo->valor())->toBe('L9')
        ->and($lote->supervisorId)->toBe(4)
        ->and($lote->dataRegistro)->toBe($data)
        ->and($lote->criadoPor)->toBe(6)
        ->and($lote->itens)->toBe([$item]);
});

it('reconstituir lote sem itens lança ValorInvalidoException', function () {
    LoteChamado::reconstituir(1, CodigoChamado::de('L'), 1, new DateTimeImmutable(), 1, []);
})->throws(ValorInvalidoException::class);