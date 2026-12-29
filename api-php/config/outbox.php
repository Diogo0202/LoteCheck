<?php

declare(strict_types=1);

return [
    'heartbeat_path' => sys_get_temp_dir().DIRECTORY_SEPARATOR.'lotecheck-outbox-heartbeat',
    'heartbeat_max_seconds' => 60,
    'lag_max_seconds' => 300,
    'backlog_max_events' => 100000,
    'metrics_path' => env('OUTBOX_METRICS_PATH'),
];
