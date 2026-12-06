<?php

declare(strict_types=1);

use App\Domain\Events\DomainEvent;
use App\Infrastructure\Projections\DimensaoSync;
use App\Infrastructure\Projections\FatoItemProjector;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

final readonly class EventoProjetorDeTeste implements DomainEvent
{
    private string $id;

    /** @param array<string,mixed> $payload */
    public function __construct(
        private string $eventType,
        private array $eventPayload,
        private int $eventVersion = 1,
        private int $authorId = 1,
        string $id = '',
    ) {
        $this->id = $id !== '' ? $id : Uuid::uuid4()->toString();
    }

    public function eventId(): string
    {
        return $this->id;
    }

    public function type(): string
    {
        return $this->eventType;
    }

    public function aggregateType(): string
    {
        return $this->eventType === 'LoteRegistrado' ? 'lote' : 'item';
    }

    public function aggregateId(): string
    {
        return '1';
    }

    public function versao(): int
    {
        return $this->eventVersion;
    }

    public function autorId(): int
    {
        return $this->authorId;
    }

    public function occurredAt(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-12-07T10:00:00-03:00');
    }

    public function payload(): array
    {
        return $this->eventPayload;
    }
}

function eventoProjetor(string $type, array $payload, int $versao = 1, string $id = ''): DomainEvent
{
    return new EventoProjetorDeTeste($type, $payload, $versao, 1, $id);
}

it('converge quando mudanças de status chegam antes do lote e registra reentregas uma vez', function (): void {
    $agora = now();
    $supervisorId = DB::table('supervisores')->insertGetId([
        'nome' => 'Supervisora Exemplo',
        'ativo' => true,
        'created_at' => $agora,
        'updated_at' => $agora,
    ]);
    $atividadeId = DB::table('catalogo_atividades')->insertGetId([
        'nome' => 'Orientação',
        'created_at' => $agora,
        'updated_at' => $agora,
    ]);
    $motivoId = DB::table('motivos_recusa')->insertGetId([
        'descricao' => 'Inferior a 5 minutos',
        'created_at' => $agora,
        'updated_at' => $agora,
    ]);

    $projetor = new FatoItemProjector(new DimensaoSync());
    $itemId = 987654;
    $recusa = eventoProjetor('ItemRecusado', [
        'item_id' => $itemId,
        'lote_codigo' => 'LC-42',
        'versao' => 2,
        'realizado' => false,
        'motivo_recusa_id' => $motivoId,
        'observacao' => 'Registro inválido',
        'autor_id' => 1,
    ], 2);
    $reabertura = eventoProjetor('ItemReaberto', [
        'item_id' => $itemId,
        'lote_codigo' => 'LC-42',
        'versao' => 3,
        'realizado' => true,
        'motivo_recusa_id' => null,
        'observacao' => null,
        'autor_id' => 1,
    ], 3);

    $projetor->projetar($reabertura);
    $projetor->projetar($recusa);
    expect(DB::table('dw.fato_item_chamado')->where('item_id', $itemId)->exists())->toBeFalse();

    $lote = eventoProjetor('LoteRegistrado', [
        'lote_id' => 1,
        'codigo' => 'LC-42',
        'supervisor_id' => $supervisorId,
        'data_registro' => '2026-12-07T10:00:00-03:00',
        'autor_id' => 1,
        'itens' => [[
            'item_id' => $itemId,
            'data_atividade' => '2035-01-02',
            'atividade_id' => $atividadeId,
            'realizado' => true,
            'versao' => 1,
            'duracao_min' => 3,
            'flag_menor_5min' => true,
        ]],
    ]);
    $projetor->projetar($lote);

    $fato = DB::table('dw.fato_item_chamado')->where('item_id', $itemId)->first();
    expect($fato)->not->toBeNull()
        ->and((int) $fato->versao)->toBe(3)
        ->and((bool) $fato->realizado)->toBeTrue()
        ->and($fato->motivo_key)->toBeNull()
        ->and((int) $fato->data_key)->toBe(20350102)
        ->and(DB::table('dw.dim_data')->where('data_key', 20350102)->exists())->toBeTrue()
        ->and(DB::table('dw.fato_status_evento')->where('item_id', $itemId)->count())->toBe(2)
        ->and(DB::table('dw.processed_events')->count())->toBe(3);

    $projetor->projetar($recusa);
    $projetor->projetar($reabertura);
    $projetor->projetar($lote);

    expect(DB::table('dw.fato_item_chamado')->where('item_id', $itemId)->count())->toBe(1)
        ->and(DB::table('dw.fato_status_evento')->where('item_id', $itemId)->count())->toBe(2)
        ->and(DB::table('dw.processed_events')->count())->toBe(3);
});
