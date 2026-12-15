<?php

declare(strict_types=1);

namespace App\Domain\Events;

use App\Domain\Exceptions\ValorInvalidoException;
use App\Domain\Lote\LoteChamado;
use DateTimeImmutable;
use DateTimeInterface;
use Ramsey\Uuid\Uuid;

final readonly class LoteRegistrado implements DomainEvent
{
    /**
     * @param  array<string,mixed>  $payload
     */
    private function __construct(
        private string $eventId,
        private string $aggregateId,
        private int $autorId,
        private DateTimeImmutable $occurredAt,
        private array $payload,
    ) {}

    public static function fromLote(LoteChamado $lote, DateTimeImmutable $agora): self
    {
        if ($lote->id === null) {
            throw new ValorInvalidoException('O lote precisa ter id para gerar o evento.');
        }

        $itens = [];
        foreach ($lote->itens as $item) {
            if ($item->id === null) {
                throw new ValorInvalidoException('Todos os itens precisam ter id para gerar o evento.');
            }
            $itens[] = [
                'item_id' => $item->id,
                'matricula' => $item->matricula,
                'celula' => $item->celula,
                'motivo_ajuste' => $item->motivoAjuste,
                'data_atividade' => $item->dataAtividade->format('Y-m-d'),
                'atividade_id' => $item->atividadeId,
                'realizado' => true,
                'versao' => 1,
                'duracao_min' => $item->intervalo?->duracaoMinutos(),
                'flag_menor_5min' => $item->intervalo?->menorQueCincoMinutos() ?? false,
            ];
        }

        return new self(
            Uuid::uuid4()->toString(),
            (string) $lote->id,
            $lote->criadoPor,
            $agora,
            [
                'lote_id' => $lote->id,
                'codigo' => $lote->codigo->valor(),
                'supervisor_id' => $lote->supervisorId,
                'data_registro' => $lote->dataRegistro->format(DateTimeInterface::ATOM),
                'autor_id' => $lote->criadoPor,
                'itens' => $itens,
            ],
        );
    }

    public function eventId(): string
    {
        return $this->eventId;
    }

    public function type(): string
    {
        return 'LoteRegistrado';
    }

    public function aggregateType(): string
    {
        return 'lote';
    }

    public function aggregateId(): string
    {
        return $this->aggregateId;
    }

    public function versao(): int
    {
        return 1;
    }

    public function autorId(): int
    {
        return $this->autorId;
    }

    public function occurredAt(): DateTimeImmutable
    {
        return $this->occurredAt;
    }

    public function payload(): array
    {
        return $this->payload;
    }
}
