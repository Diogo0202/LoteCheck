<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

final class OutboxStatusCommand extends Command
{
    protected $signature = 'outbox:status {--export : Publica métricas para o coletor Prometheus}';

    protected $description = 'Verifica atividade do worker e atraso das projeções';

    public function handle(): int
    {
        $path = config('outbox.heartbeat_path');
        clearstatcache(true, $path);
        $lastPoll = is_file($path) ? filemtime($path) : false;
        $heartbeatAge = $lastPoll === false ? null : max(0, time() - $lastPoll);
        $metrics = [
            'lotecheck_outbox_collected_timestamp_seconds' => time(),
            'lotecheck_outbox_last_poll_timestamp_seconds' => $lastPoll === false ? 0 : $lastPoll,
            'lotecheck_outbox_database_available' => 0,
            'lotecheck_outbox_heartbeat_limit_seconds' => (int) config('outbox.heartbeat_max_seconds'),
            'lotecheck_outbox_lag_limit_seconds' => (int) config('outbox.lag_max_seconds'),
            'lotecheck_outbox_backlog_limit' => (int) config('outbox.backlog_max_events'),
        ];

        try {
            $stats = DB::table('outbox_events')
                ->whereNull('published_at')
                ->selectRaw('count(*) AS pendentes, count(*) FILTER (WHERE attempts > 0) AS com_falhas')
                ->selectRaw('coalesce(greatest(0, floor(extract(epoch from (now() - min(occurred_at))))), 0) AS atraso_segundos')
                ->first();
            if ($stats === null) {
                throw new RuntimeException('Consulta de saúde sem resultado.');
            }
            if ($this->option('export')) {
                $metrics['lotecheck_outbox_events'] = DB::table('outbox_events')->count();
            }
        } catch (Throwable) {
            $this->publicarMetricas($metrics);
            $this->line('{"status":"indisponivel","motivo":"consulta_outbox"}');

            return self::FAILURE;
        }

        $pendentes = (int) $stats->pendentes;
        $comFalhas = (int) $stats->com_falhas;
        $atraso = (int) $stats->atraso_segundos;
        $metrics['lotecheck_outbox_database_available'] = 1;
        $metrics['lotecheck_outbox_pending'] = $pendentes;
        $metrics['lotecheck_outbox_failed_pending'] = $comFalhas;
        $metrics['lotecheck_outbox_lag_seconds'] = $atraso;
        if (! $this->publicarMetricas($metrics)) {
            $this->line('{"status":"indisponivel","motivo":"exportacao_metricas"}');

            return self::FAILURE;
        }
        $motivos = [];
        if ($heartbeatAge === null || $heartbeatAge > config('outbox.heartbeat_max_seconds')) {
            $motivos[] = 'worker_sem_atividade';
        }
        if ($atraso > config('outbox.lag_max_seconds')) {
            $motivos[] = 'projecoes_atrasadas';
        }
        if ($pendentes > config('outbox.backlog_max_events')) {
            $motivos[] = 'fila_acima_do_limite';
        }

        $this->line(json_encode([
            'status' => $motivos === [] ? 'ok' : 'alerta',
            'motivos' => $motivos,
            'atividade_worker_segundos' => $heartbeatAge,
            'pendentes' => $pendentes,
            'com_falhas' => $comFalhas,
            'atraso_segundos' => $atraso,
        ], JSON_THROW_ON_ERROR));

        return $motivos === [] ? self::SUCCESS : self::FAILURE;
    }

    /** @param array<string, int> $metrics */
    private function publicarMetricas(array $metrics): bool
    {
        if (! $this->option('export')) {
            return true;
        }

        $path = config('outbox.metrics_path');
        if (! is_string($path) || $path === '' || ! is_dir(dirname($path))) {
            return false;
        }

        $temporary = tempnam(dirname($path), '.outbox-');
        if ($temporary === false) {
            return false;
        }

        try {
            $lines = [];
            foreach ($metrics as $name => $value) {
                $lines[] = "# TYPE {$name} gauge\n{$name} {$value}";
            }
            $content = implode("\n", $lines)."\n";

            return file_put_contents($temporary, $content) === strlen($content)
                && chmod($temporary, 0644)
                && rename($temporary, $path);
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
    }
}
