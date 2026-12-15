<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;

trait RefreshTestDatabase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $connection = DB::connection();

        if ($connection->getDriverName() !== 'pgsql'
            || $connection->getConfig('host') !== 'postgres-test'
            || preg_match('/^lotecheck_test(_[a-z0-9]+)?$/', (string) $connection->getDatabaseName()) !== 1
            || $connection->getConfig('username') !== 'lotecheck_test') {
            throw new RuntimeException(
                'A suíte exige o PostgreSQL isolado postgres-test/lotecheck_test. Verifique a configuração e o cache do Laravel.',
            );
        }
    }
}
