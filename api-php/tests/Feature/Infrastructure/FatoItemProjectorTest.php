<?php

declare(strict_types=1);

use App\Domain\Events\DomainEvent;
use App\Infrastructure\Projections\DimensaoSync;
use App\Infrastructure\Projections\FatoItemProjector;
use App\Infrastructure\Protecao\CifraDeCampo;
use App\Models\User;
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

function eventoProjetor(string $type, array $payload, int $versao = 1, string $id = '', int $autorId = 1): DomainEvent
{
    return new EventoProjetorDeTeste($type, $payload, $versao, $autorId, $id);
}

/** @return array{supervisor: int, atividade: int, autor: int} */
function catalogoDoProjetor(): array
{
    $agora = now();

    return [
        'supervisor' => DB::table('supervisores')->insertGetId([
            'nome' => 'Supervisora Exemplo',
            'ativo' => true,
            'created_at' => $agora,
            'updated_at' => $agora,
        ]),
        'atividade' => DB::table('catalogo_atividades')->insertGetId([
            'nome' => 'Orientação',
            'created_at' => $agora,
            'updated_at' => $agora,
        ]),
        'autor' => User::factory()->create(['nome' => 'Lúcia'])->id,
    ];
}

it('projeta colaborador, motivo do ajuste, autor e data local do registro no fato do item', function (): void {
    $catalogo = catalogoDoProjetor();
    $projetor = new FatoItemProjector(new DimensaoSync);
    $item = fn (int $id, string $matricula, ?string $celula, ?string $motivo): array => [
        'item_id' => $id,
        'matricula_cifrada' => app(CifraDeCampo::class)->cifrar($matricula),
        'matricula_hmac' => app(CifraDeCampo::class)->indice($matricula),
        'celula' => $celula,
        'motivo_ajuste' => $motivo,
        'data_atividade' => '2026-12-05',
        'atividade_id' => $catalogo['atividade'],
        'realizado' => true,
        'versao' => 1,
        'duracao_min' => 10,
        'flag_menor_5min' => false,
    ];

    $projetor->projetar(eventoProjetor('LoteRegistrado', [
        'lote_id' => 1,
        'codigo' => 'LC-1',
        'supervisor_id' => $catalogo['supervisor'],
        'data_registro' => '2026-12-06T01:30:00+00:00',
        'autor_id' => $catalogo['autor'],
        'itens' => [
            $item(1, '123', 'Célula A', 'Atraso  no registro'),
            $item(2, '123', null, ' atraso no REGISTRO '),
            $item(3, '456', 'Célula B', '   '),
        ],
    ], autorId: $catalogo['autor']));

    $fatos = DB::table('dw.fato_item_chamado as f')
        ->join('dw.dim_colaborador as c', 'c.colaborador_key', '=', 'f.colaborador_key')
        ->join('dw.dim_usuario as u', 'u.usuario_key', '=', 'f.autor_key')
        ->leftJoin('dw.dim_motivo_ajuste as m', 'm.motivo_ajuste_key', '=', 'f.motivo_ajuste_key')
        ->orderBy('f.item_id')
        ->get(['f.data_registro_key', 'c.matricula', 'c.celula', 'm.descricao', 'u.usuario_id']);

    expect($fatos->pluck('data_registro_key')->map(fn ($v) => (int) $v)->all())->toBe([20261205, 20261205, 20261205])
        ->and($fatos->pluck('matricula')->map(fn ($m) => app(CifraDeCampo::class)->decifrar($m))->all())->toBe(['123', '123', '456'])
        ->and($fatos->pluck('matricula')->contains('123'))->toBeFalse()
        ->and($fatos->pluck('celula')->all())->toBe(['Célula A', 'Célula A', 'Célula B'])
        ->and($fatos->pluck('descricao')->all())->toBe(['Atraso no registro', 'Atraso no registro', null])
        ->and($fatos->pluck('usuario_id')->map(fn ($v) => (int) $v)->unique()->all())->toBe([$catalogo['autor']])
        ->and(DB::table('dw.dim_colaborador')->count())->toBe(2)
        ->and(DB::table('dw.dim_motivo_ajuste')->count())->toBe(1);

    $dia = DB::table('dw.dim_data')->where('data_key', 20261205)->first();
    expect((int) $dia->trimestre)->toBe(4)
        ->and($dia->nome_mes)->toBe('dezembro')
        ->and((bool) $dia->fim_de_semana)->toBeTrue();
});

it('aceita eventos de lote gravados antes de o payload trazer matrícula e motivo do ajuste', function (): void {
    $catalogo = catalogoDoProjetor();

    (new FatoItemProjector(new DimensaoSync))->projetar(eventoProjetor('LoteRegistrado', [
        'lote_id' => 1,
        'codigo' => 'LC-ANTIGO',
        'supervisor_id' => $catalogo['supervisor'],
        'data_registro' => '2026-12-05T10:00:00-03:00',
        'autor_id' => $catalogo['autor'],
        'itens' => [[
            'item_id' => 77,
            'data_atividade' => '2026-12-05',
            'atividade_id' => $catalogo['atividade'],
            'realizado' => true,
            'versao' => 1,
            'duracao_min' => 10,
            'flag_menor_5min' => false,
        ]],
    ], autorId: $catalogo['autor']));

    $fato = DB::table('dw.fato_item_chamado')->where('item_id', 77)->first();
    expect($fato->colaborador_key)->toBeNull()
        ->and($fato->motivo_ajuste_key)->toBeNull()
        ->and((int) $fato->data_registro_key)->toBe(20261205);
});

it('converge quando mudanças de status chegam antes do lote e registra reentregas uma vez', function (): void {
    $agora = now();
    $autorId = User::factory()->create()->id;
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

    $projetor = new FatoItemProjector(new DimensaoSync);
    $itemId = 987654;
    $recusa = eventoProjetor('ItemRecusado', [
        'item_id' => $itemId,
        'lote_codigo' => 'LC-42',
        'versao' => 2,
        'realizado' => false,
        'motivo_recusa_id' => $motivoId,
        'observacao' => 'Registro inválido',
        'autor_id' => $autorId,
    ], 2, autorId: $autorId);
    $reabertura = eventoProjetor('ItemReaberto', [
        'item_id' => $itemId,
        'lote_codigo' => 'LC-42',
        'versao' => 3,
        'realizado' => true,
        'motivo_recusa_id' => null,
        'observacao' => null,
        'autor_id' => $autorId,
    ], 3, autorId: $autorId);

    $projetor->projetar($reabertura);
    $projetor->projetar($recusa);
    expect(DB::table('dw.fato_item_chamado')->where('item_id', $itemId)->exists())->toBeFalse();

    $lote = eventoProjetor('LoteRegistrado', [
        'lote_id' => 1,
        'codigo' => 'LC-42',
        'supervisor_id' => $supervisorId,
        'data_registro' => '2026-12-07T10:00:00-03:00',
        'autor_id' => $autorId,
        'itens' => [[
            'item_id' => $itemId,
            'data_atividade' => '2035-01-02',
            'atividade_id' => $atividadeId,
            'realizado' => true,
            'versao' => 1,
            'duracao_min' => 3,
            'flag_menor_5min' => true,
        ]],
    ], autorId: $autorId);
    $projetor->projetar($lote);

    $fato = DB::table('dw.fato_item_chamado')->where('item_id', $itemId)->first();
    expect($fato)->not->toBeNull()
        ->and((int) $fato->versao)->toBe(3)
        ->and((bool) $fato->realizado)->toBeTrue()
        ->and($fato->motivo_key)->toBeNull()
        ->and((int) $fato->data_key)->toBe(20350102)
        ->and(DB::table('dw.dim_data')->where('data_key', 20350102)->exists())->toBeTrue()
        ->and(DB::table('dw.fato_status_evento')->where('item_id', $itemId)->count())->toBe(2)
        ->and(DB::table('dw.fato_status_evento')->where('item_id', $itemId)->distinct()->pluck('data_key')->map(fn ($v) => (int) $v)->all())->toBe([20261207])
        ->and(DB::table('dw.fato_status_evento as s')->join('dw.dim_usuario as u', 'u.usuario_key', '=', 's.autor_key')
            ->where('s.item_id', $itemId)->where('u.usuario_id', $autorId)->count())->toBe(2)
        ->and(DB::table('dw.processed_events')->count())->toBe(3);

    $projetor->projetar($recusa);
    $projetor->projetar($reabertura);
    $projetor->projetar($lote);

    expect(DB::table('dw.fato_item_chamado')->where('item_id', $itemId)->count())->toBe(1)
        ->and(DB::table('dw.fato_status_evento')->where('item_id', $itemId)->count())->toBe(2)
        ->and(DB::table('dw.processed_events')->count())->toBe(3);
});
