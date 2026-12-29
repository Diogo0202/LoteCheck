<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $nome = config('database.worker_username');
        if (! is_string($nome) || $nome === '') {
            return;
        }

        $papel = DB::selectOne('SELECT quote_ident(rolname) AS identificador FROM pg_roles WHERE rolname = ?', [$nome]);
        if ($papel === null) {
            return;
        }

        DB::statement("GRANT SELECT, UPDATE ON public.outbox_events TO {$papel->identificador}");
        DB::statement("GRANT SELECT ON public.supervisores, public.catalogo_atividades, public.motivos_recusa TO {$papel->identificador}");
        DB::statement("GRANT SELECT (id, nome) ON public.users TO {$papel->identificador}");
    }

    public function down(): void
    {
        // O script de papéis também concede esses privilégios em instalações existentes.
    }
};
