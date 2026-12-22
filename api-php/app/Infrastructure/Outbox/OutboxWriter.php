<?php

declare(strict_types=1);

namespace App\Infrastructure\Outbox;

use App\Domain\Events\DomainEvent;
use App\Domain\Repositories\EventPublisher;
use App\Infrastructure\Persistence\Eloquent\OutboxEventModel;
use App\Infrastructure\Protecao\CifraDeCampo;
use DateTimeInterface;

/**
 * Grava eventos em outbox_events; deve ser chamado dentro da mesma transação do OLTP.
 *
 * A matrícula dos itens nunca é persistida em claro: o payload gravado traz `matricula_cifrada`
 * (AES-256-GCM) e `matricula_hmac` (índice determinístico) no lugar de `matricula`.
 */
final class OutboxWriter implements EventPublisher
{
    public function __construct(private readonly CifraDeCampo $cifra) {}

    public function publicar(DomainEvent ...$eventos): void
    {
        foreach ($eventos as $evento) {
            OutboxEventModel::query()->create([
                'id' => $evento->eventId(),
                'aggregate_type' => $evento->aggregateType(),
                'aggregate_id' => $evento->aggregateId(),
                'type' => $evento->type(),
                'payload' => $this->protegerPayload($evento->payload()),
                'occurred_at' => $evento->occurredAt()->format(DateTimeInterface::ATOM),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function protegerPayload(array $payload): array
    {
        $itens = $payload['itens'] ?? null;
        if (! is_array($itens)) {
            return $payload;
        }

        $protegidos = [];
        foreach ($itens as $chave => $item) {
            if (is_array($item) && is_string($item['matricula'] ?? null)) {
                $matricula = $item['matricula'];
                unset($item['matricula']);
                $item['matricula_cifrada'] = $this->cifra->cifrar($matricula);
                $item['matricula_hmac'] = $this->cifra->indice($matricula);
            }
            $protegidos[$chave] = $item;
        }
        $payload['itens'] = $protegidos;

        return $payload;
    }
}
