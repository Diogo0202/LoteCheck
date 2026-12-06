<?php

declare(strict_types=1);

namespace App\Infrastructure\Outbox;

use App\Infrastructure\Factories\DomainEventFactory;
use App\Infrastructure\Persistence\Eloquent\OutboxEventModel;
use App\Infrastructure\Projections\FatoItemProjector;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

final readonly class OutboxRelay
{
    public function __construct(
        private DomainEventFactory $eventFactory,
        private FatoItemProjector $projector,
    ) {
    }

    /** Processa até 100 mensagens prontas e devolve quantas foram projetadas. */
    public function processarPendentes(int $limite = 100): int
    {
        if ($limite < 1 || $limite > 100) {
            throw new \InvalidArgumentException('O limite deve estar entre 1 e 100.');
        }

        return DB::transaction(function () use ($limite): int {
            $mensagens = OutboxEventModel::query()
                ->whereNull('published_at')
                ->where(function (Builder $query): void {
                    $query->whereRaw('attempts = 0')
                        ->orWhereNull('last_error')
                        ->orWhereRaw("substring(last_error from '^retry-after:([^[:cntrl:]]+)') IS NULL")
                        ->orWhereRaw("substring(last_error from '^retry-after:([^[:cntrl:]]+)')::timestamptz <= now()");
                })
                ->orderBy('occurred_at')
                ->orderBy('id')
                ->lock('FOR UPDATE SKIP LOCKED')
                ->limit($limite)
                ->get();

            $projetadas = 0;
            foreach ($mensagens as $mensagem) {
                try {
                    // Savepoint is important: an invalid event must not leave this transaction
                    // aborted or prevent later locked messages from being projected.
                    DB::transaction(function () use ($mensagem): void {
                        $evento = $this->eventFactory->fromOutboxRow($mensagem);
                        $this->projector->projetar($evento);

                        $mensagem->attempts++;
                        $mensagem->last_error = null;
                        $mensagem->published_at = now();
                        $mensagem->save();
                    });
                    $projetadas++;
                } catch (Throwable $erro) {
                    $mensagem->attempts++;
                    $delay = min(60, 2 ** min($mensagem->attempts, 6));
                    $retryAfter = now()->addSeconds($delay)->toIso8601String();
                    $mensagem->last_error = mb_substr("retry-after:{$retryAfter}\n".$erro::class.': '.$erro->getMessage(), 0, 4000);
                    $mensagem->save();

                    Log::warning('Falha ao projetar evento do outbox.', [
                        'event_id' => $mensagem->id,
                        'attempts' => $mensagem->attempts,
                        'error' => $mensagem->last_error,
                    ]);
                }
            }

            return $projetadas;
        });
    }
}
