<?php

declare(strict_types=1);

namespace App\Domain\Events;

use App\Domain\Exceptions\ValorInvalidoException;
use App\Domain\Lote\ItemChamado;
use DateTimeImmutable;
use Ramsey\Uuid\Uuid;

/**
 * Base comum de ItemRecusado / ItemReaberto.
 */
abstract readonly class EventoDeItem implements DomainEvent
{
    /**
     * @param array<string,mixed> $payload
     */
    final protected function __construct(
        private string $eventId,
        private string $aggregateId,
        private int $versaoItem,
        private int $autorId,
        private DateTimeImmutable $occurredAt,
        private array $payload,
    ) {
    }

    final public static function fromItem(ItemChamado $novo, string $loteCodigo, int $autorId, DateTimeImmutable $agora): static
    {
        if ($novo->id === null) {
            throw new ValorInvalidoException('O item precisa ter id para gerar o evento.');
        }

        return new static(
            Uuid::uuid4()->toString(),
            (string) $novo->id,
            $novo->versao,
            $autorId,
            $agora,
            [
                'item_id' => $novo->id,
                'lote_codigo' => $loteCodigo,
                'versao' => $novo->versao,
                'realizado' => $novo->realizado,
                'motivo_recusa_id' => $novo->motivoRecusaId,
                'observacao' => $novo->observacao,
                'autor_id' => $autorId,
            ],
        );
    }

    final public function eventId(): string
    {
        return $this->eventId;
    }

    final public function aggregateType(): string
    {
        return 'item';
    }

    final public function aggregateId(): string
    {
        return $this->aggregateId;
    }

    final public function versao(): int
    {
        return $this->versaoItem;
    }

    final public function autorId(): int
    {
        return $this->autorId;
    }

    final public function occurredAt(): DateTimeImmutable
    {
        return $this->occurredAt;
    }

    final public function payload(): array
    {
        return $this->payload;
    }
}