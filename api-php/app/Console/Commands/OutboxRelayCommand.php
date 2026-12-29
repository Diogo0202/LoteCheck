<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Infrastructure\Outbox\OutboxRelay;
use Illuminate\Console\Command;

final class OutboxRelayCommand extends Command
{
    protected $signature = 'outbox:relay {--once : Processa uma única leva elegível}';

    protected $description = 'Projeta eventos pendentes do outbox no armazém de dados';

    public function handle(OutboxRelay $relay): int
    {
        do {
            $count = $relay->processarPendentes();
            $this->line("Eventos projetados: {$count}");

            if ($this->option('once')) {
                return self::SUCCESS;
            }

            if (! touch(config('outbox.heartbeat_path'))) {
                $this->error('Não foi possível registrar a atividade do worker.');

                return self::FAILURE;
            }

            // Wait both after failures and empty polls; backoff in the query controls retries.
            sleep($count === 100 ? 0 : 1);
        } while (true);
    }
}
