<?php

declare(strict_types=1);

use App\Domain\Events\ItemReaberto;
use App\Domain\Events\ItemRecusado;
use App\Domain\Events\LoteRegistrado;
use App\Domain\Exceptions\ValorInvalidoException;
use App\Domain\Lote\CodigoChamado;
use App\Domain\Lote\Intervalo;
use App\Domain\Lote\ItemChamado;
use App\Domain\Lote\LoteChamado;

function loteComIds(): LoteChamado
{
    $mk = fn (string $fim) => ItemChamado::novo(
        1,
        '999',
        null,
        new DateTimeImmutable('2025-03-10'),
        Intervalo::de('08:00', $fim),
        4,
    );

    return (new LoteChamado(
        null,
        CodigoChamado::de('CH-1'),
        3,
        new DateTimeImmutable('2025-03-10T09:00:00-03:00'),
        8,
        [$mk('08:03'), $mk('09:00')],
    ))->comIds(20, [201, 202]);
}

it('LoteRegistrado expõe metadados e payload completo', function () {
    $agora = new DateTimeImmutable('2025-03-10T09:05:00-03:00');
    $e = LoteRegistrado::fromLote(loteComIds(), $agora);

    expect($e->type())->toBe('LoteRegistrado')
        ->and($e->aggregateType())->toBe('lote')
        ->and($e->aggregateId())->toBe('20')
        ->and($e->versao())->toBe(1)
        ->and($e->autorId())->toBe(8)
        ->and($e->occurredAt())->toBe($agora)
        ->and($e->eventId())->toMatch('/^[0-9a-f]{8}-[0-9a-f]{4}-[47][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/')
        ->and($e->payload())->toBe([
            'lote_id' => 20,
            'codigo' => 'CH-1',
            'supervisor_id' => 3,
            'data_registro' => '2025-03-10T09:00:00-03:00',
            'autor_id' => 8,
            'itens' => [
                ['item_id' => 201, 'matricula' => '999', 'celula' => null, 'motivo_ajuste' => null, 'data_atividade' => '2025-03-10', 'atividade_id' => 4, 'realizado' => true, 'versao' => 1, 'duracao_min' => 3, 'flag_menor_5min' => true],
                ['item_id' => 202, 'matricula' => '999', 'celula' => null, 'motivo_ajuste' => null, 'data_atividade' => '2025-03-10', 'atividade_id' => 4, 'realizado' => true, 'versao' => 1, 'duracao_min' => 60, 'flag_menor_5min' => false],
            ],
        ]);
});

it('LoteRegistrado gera eventIds distintos', function () {
    $a = LoteRegistrado::fromLote(loteComIds(), new DateTimeImmutable);
    $b = LoteRegistrado::fromLote(loteComIds(), new DateTimeImmutable);

    expect($a->eventId())->not->toBe($b->eventId());
});

it('LoteRegistrado exige lote e itens com id', function () {
    $lote = new LoteChamado(null, CodigoChamado::de('X'), 1, new DateTimeImmutable, 1, [
        ItemChamado::novo(null, '1', null, new DateTimeImmutable, Intervalo::de('08:00', '09:00'), 1),
    ]);

    LoteRegistrado::fromLote($lote, new DateTimeImmutable);
})->throws(ValorInvalidoException::class);

it('ItemRecusado expõe metadados e payload completo', function () {
    $item = loteComIds()->itens[0]->recusar(5, 'sem registro');
    $agora = new DateTimeImmutable('2025-03-11T10:00:00-03:00');
    $e = ItemRecusado::fromItem($item, 'CH-1', 9, $agora);

    expect($e->type())->toBe('ItemRecusado')
        ->and($e->aggregateType())->toBe('item')
        ->and($e->aggregateId())->toBe('201')
        ->and($e->versao())->toBe(2)
        ->and($e->autorId())->toBe(9)
        ->and($e->occurredAt())->toBe($agora)
        ->and($e->eventId())->toBeString()->not->toBeEmpty()
        ->and($e->payload())->toBe([
            'item_id' => 201,
            'lote_codigo' => 'CH-1',
            'versao' => 2,
            'realizado' => false,
            'motivo_recusa_id' => 5,
            'observacao' => 'sem registro',
            'autor_id' => 9,
        ]);
});

it('ItemReaberto expõe metadados e payload completo', function () {
    $item = loteComIds()->itens[1]->recusar(5, 'o')->reabrir();
    $e = ItemReaberto::fromItem($item, 'CH-1', 9, new DateTimeImmutable('2025-03-11T10:00:00-03:00'));

    expect($e->type())->toBe('ItemReaberto')
        ->and($e->aggregateId())->toBe('202')
        ->and($e->versao())->toBe(3)
        ->and($e->payload())->toBe([
            'item_id' => 202,
            'lote_codigo' => 'CH-1',
            'versao' => 3,
            'realizado' => true,
            'motivo_recusa_id' => null,
            'observacao' => null,
            'autor_id' => 9,
        ]);
});

it('eventos de item exigem item com id', function () {
    $item = ItemChamado::novo(null, '1', null, new DateTimeImmutable, Intervalo::de('08:00', '09:00'), 1)->recusar(1);

    ItemRecusado::fromItem($item, 'X', 1, new DateTimeImmutable);
})->throws(ValorInvalidoException::class);
