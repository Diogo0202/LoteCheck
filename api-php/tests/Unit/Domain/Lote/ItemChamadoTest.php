<?php

declare(strict_types=1);

use App\Domain\Exceptions\MotivoObrigatorioException;
use App\Domain\Exceptions\ValorInvalidoException;
use App\Domain\Lote\CodigoChamado;
use App\Domain\Lote\Intervalo;
use App\Domain\Lote\ItemChamado;
use App\Domain\Lote\LoteChamado;
use App\Domain\Lote\StatusItem;

function itemExemplo(string $matricula = '12345'): ItemChamado
{
    return ItemChamado::novo(
        3,
        $matricula,
        'CEL-1',
        new DateTimeImmutable('2025-03-10'),
        Intervalo::de('08:00', '08:30'),
        7,
        'ajuste',
    );
}

it('cria item novo realizado, versao 1 e sem id', function () {
    $i = itemExemplo();

    expect($i->id)->toBeNull()
        ->and($i->realizado)->toBeTrue()
        ->and($i->versao)->toBe(1)
        ->and($i->motivoRecusaId)->toBeNull()
        ->and($i->observacao)->toBeNull()
        ->and($i->status())->toBe(StatusItem::Realizado)
        ->and($i->motivoAjuste)->toBe('ajuste');
});

it('rejeita matrícula vazia', function () {
    itemExemplo('  ');
})->throws(ValorInvalidoException::class);

it('recusa gerando nova instância sem alterar a original', function () {
    $orig = itemExemplo()->comId(10);
    $rec = $orig->recusar(2, 'obs');

    expect($rec)->not->toBe($orig)
        ->and($rec->id)->toBe(10)
        ->and($rec->realizado)->toBeFalse()
        ->and($rec->motivoRecusaId)->toBe(2)
        ->and($rec->observacao)->toBe('obs')
        ->and($rec->versao)->toBe(2)
        ->and($rec->status())->toBe(StatusItem::Recusado)
        ->and($orig->realizado)->toBeTrue()
        ->and($orig->motivoRecusaId)->toBeNull()
        ->and($orig->versao)->toBe(1);
});

it('recusar sem motivo lança MotivoObrigatorioException', function () {
    itemExemplo()->recusar(null, 'obs');
})->throws(MotivoObrigatorioException::class);

it('reabrir limpa motivo e observação e volta a realizado', function () {
    $rec = itemExemplo()->recusar(2, 'obs');
    $reab = $rec->reabrir();

    expect($reab->realizado)->toBeTrue()
        ->and($reab->motivoRecusaId)->toBeNull()
        ->and($reab->observacao)->toBeNull()
        ->and($rec->realizado)->toBeFalse()
        ->and($rec->motivoRecusaId)->toBe(2);
});

it('cloneComStatus(true) ignora motivo e observação informados', function () {
    $i = itemExemplo()->cloneComStatus(true, 5, 'x');

    expect($i->motivoRecusaId)->toBeNull()->and($i->observacao)->toBeNull();
});

it('incrementa versões 1 -> 2 -> 3', function () {
    $i1 = itemExemplo();
    $i2 = $i1->recusar(1);
    $i3 = $i2->reabrir();

    expect([$i1->versao, $i2->versao, $i3->versao])->toBe([1, 2, 3]);
});

it('preserva os demais campos ao clonar', function () {
    $i = itemExemplo()->comId(4);
    $r = $i->recusar(1);

    expect($r->matricula)->toBe('12345')
        ->and($r->celula)->toBe('CEL-1')
        ->and($r->linhaPlanilha)->toBe(3)
        ->and($r->atividadeId)->toBe(7)
        ->and($r->intervalo)->toBe($i->intervalo)
        ->and($r->dataAtividade)->toBe($i->dataAtividade);
});

it('comId devolve nova instância com id', function () {
    $i = itemExemplo();
    $c = $i->comId(99);

    expect($c->id)->toBe(99)->and($i->id)->toBeNull()->and($c->versao)->toBe(1);
});

it('LoteChamado exige ao menos um item', function () {
    new LoteChamado(null, CodigoChamado::de('L1'), 1, new DateTimeImmutable(), 1, []);
})->throws(ValorInvalidoException::class);

it('LoteChamado comIds atribui ids ao lote e aos itens na ordem', function () {
    $lote = new LoteChamado(
        null,
        CodigoChamado::de('L1'),
        1,
        new DateTimeImmutable('2025-03-10T10:00:00-03:00'),
        2,
        [itemExemplo('1'), itemExemplo('2')],
    );

    $novo = $lote->comIds(50, [100, 101]);

    expect($novo->id)->toBe(50)
        ->and($novo->itens[0]->id)->toBe(100)
        ->and($novo->itens[1]->id)->toBe(101)
        ->and($lote->id)->toBeNull()
        ->and($lote->itens[0]->id)->toBeNull();
});

it('LoteChamado comIds rejeita quantidade divergente de ids', function () {
    $lote = new LoteChamado(null, CodigoChamado::de('L1'), 1, new DateTimeImmutable(), 1, [itemExemplo()]);
    $lote->comIds(1, [1, 2]);
})->throws(ValorInvalidoException::class);