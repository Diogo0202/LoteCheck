<?php

declare(strict_types=1);

use App\Infrastructure\Protecao\CifraDeCampo;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Cifra a matrícula do colaborador em repouso (SEC-02/SEC-03):
 * - itens_chamado.matricula vira text cifrado e ganha matricula_hmac (índice determinístico) para as contagens;
 * - dw.dim_colaborador guarda a matrícula cifrada e passa a ter chave natural em matricula_hmac;
 * - o payload dos eventos LoteRegistrado em outbox_events troca `matricula` por `matricula_cifrada` + `matricula_hmac`.
 *
 * Os dados existentes são migrados em blocos de 1.000 linhas, cada bloco em sua transação. A migration é
 * idempotente: valores já cifrados são reconhecidos e reaproveitados, então uma execução interrompida pode ser repetida.
 */
return new class extends Migration
{
    /** Cada bloco confirma a própria transação; a execução interrompida é retomada de onde parou. */
    public $withinTransaction = false;

    private const TAMANHO_BLOCO = 1000;

    private const CAMINHO_MATRICULA_NO_PAYLOAD = '$.itens[*].matricula';

    private const CAMINHO_MATRICULA_CIFRADA_NO_PAYLOAD = '$.itens[*].matricula_cifrada';

    public function up(): void
    {
        $cifra = app(CifraDeCampo::class);

        DB::statement('ALTER TABLE itens_chamado ALTER COLUMN matricula TYPE text');
        DB::statement('ALTER TABLE itens_chamado ADD COLUMN IF NOT EXISTS matricula_hmac char(64) NULL');
        DB::statement('ALTER TABLE dw.dim_colaborador ALTER COLUMN matricula TYPE text');
        DB::statement('ALTER TABLE dw.dim_colaborador ADD COLUMN IF NOT EXISTS matricula_hmac char(64) NULL');
        DB::statement('ALTER TABLE dw.dim_colaborador DROP CONSTRAINT IF EXISTS dim_colaborador_matricula_key');

        $this->cifrarItens($cifra);
        $this->cifrarColaboradores($cifra);
        $this->cifrarOutbox($cifra);

        DB::statement('ALTER TABLE itens_chamado ALTER COLUMN matricula_hmac SET NOT NULL');
        DB::statement('CREATE INDEX IF NOT EXISTS idx_itens_lote_matricula_hmac ON itens_chamado (lote_id, matricula_hmac)');
        DB::statement('ALTER TABLE dw.dim_colaborador ALTER COLUMN matricula_hmac SET NOT NULL');
        DB::statement('ALTER TABLE dw.dim_colaborador DROP CONSTRAINT IF EXISTS dim_colaborador_matricula_hmac_key');
        DB::statement('ALTER TABLE dw.dim_colaborador ADD CONSTRAINT dim_colaborador_matricula_hmac_key UNIQUE (matricula_hmac)');
    }

    public function down(): void
    {
        $cifra = app(CifraDeCampo::class);

        $this->decifrarOutbox($cifra);
        $this->decifrarColaboradores($cifra);
        $this->decifrarItens($cifra);

        DB::statement('DROP INDEX IF EXISTS idx_itens_lote_matricula_hmac');
        DB::statement('ALTER TABLE itens_chamado DROP COLUMN IF EXISTS matricula_hmac');
        DB::statement('ALTER TABLE itens_chamado ALTER COLUMN matricula TYPE varchar(255)');

        DB::statement('ALTER TABLE dw.dim_colaborador DROP CONSTRAINT IF EXISTS dim_colaborador_matricula_hmac_key');
        DB::statement('ALTER TABLE dw.dim_colaborador DROP COLUMN IF EXISTS matricula_hmac');
        DB::statement('ALTER TABLE dw.dim_colaborador ALTER COLUMN matricula TYPE varchar');
        DB::statement('ALTER TABLE dw.dim_colaborador DROP CONSTRAINT IF EXISTS dim_colaborador_matricula_key');
        DB::statement('ALTER TABLE dw.dim_colaborador ADD CONSTRAINT dim_colaborador_matricula_key UNIQUE (matricula)');
    }

    /**
     * Devolve [valor cifrado, índice HMAC]; um valor que já está cifrado é reaproveitado.
     *
     * @return array{0: string, 1: string}
     */
    private function proteger(CifraDeCampo $cifra, string $valor): array
    {
        if ($cifra->temFormatoCifrado($valor)) {
            return [$valor, $cifra->indice($cifra->decifrar($valor))];
        }

        return [$cifra->cifrar($valor), $cifra->indice($valor)];
    }

    private function revelar(CifraDeCampo $cifra, string $valor): string
    {
        return $cifra->temFormatoCifrado($valor) ? $cifra->decifrar($valor) : $valor;
    }

    private function cifrarItens(CifraDeCampo $cifra): void
    {
        do {
            $migradas = DB::transaction(function () use ($cifra): int {
                $linhas = DB::select(
                    'SELECT id, matricula FROM itens_chamado WHERE matricula_hmac IS NULL ORDER BY id LIMIT '.self::TAMANHO_BLOCO.' FOR UPDATE',
                );
                $valores = [];
                $bindings = [];
                foreach ($linhas as $linha) {
                    [$cifrado, $indice] = $this->proteger($cifra, (string) $linha->matricula);
                    $valores[] = '(?::bigint, ?::text, ?::char(64))';
                    array_push($bindings, $linha->id, $cifrado, $indice);
                }
                if ($valores !== []) {
                    DB::update(
                        'UPDATE itens_chamado i SET matricula = v.matricula, matricula_hmac = v.indice '
                        .'FROM (VALUES '.implode(', ', $valores).') AS v(id, matricula, indice) WHERE i.id = v.id',
                        $bindings,
                    );
                }

                return count($linhas);
            });
        } while ($migradas > 0);
    }

    private function decifrarItens(CifraDeCampo $cifra): void
    {
        $ultimoId = 0;
        do {
            [$processadas, $ultimoId] = DB::transaction(function () use ($cifra, $ultimoId): array {
                $linhas = DB::select(
                    'SELECT id, matricula FROM itens_chamado WHERE id > ? ORDER BY id LIMIT '.self::TAMANHO_BLOCO.' FOR UPDATE',
                    [$ultimoId],
                );
                $valores = [];
                $bindings = [];
                foreach ($linhas as $linha) {
                    $valores[] = '(?::bigint, ?::text)';
                    array_push($bindings, $linha->id, $this->revelar($cifra, (string) $linha->matricula));
                    $ultimoId = (int) $linha->id;
                }
                if ($valores !== []) {
                    DB::update(
                        'UPDATE itens_chamado i SET matricula = v.matricula '
                        .'FROM (VALUES '.implode(', ', $valores).') AS v(id, matricula) WHERE i.id = v.id',
                        $bindings,
                    );
                }

                return [count($linhas), $ultimoId];
            });
        } while ($processadas === self::TAMANHO_BLOCO);
    }

    /**
     * A dimensão é pequena (um registro por colaborador); duplicidades que surgirem do HMAC sobre o texto sem
     * espaços nas pontas são fundidas, reapontando os fatos para o registro que permanece.
     */
    private function cifrarColaboradores(CifraDeCampo $cifra): void
    {
        do {
            $migradas = DB::transaction(function () use ($cifra): int {
                $linhas = DB::select(
                    'SELECT colaborador_key, matricula, celula FROM dw.dim_colaborador '
                    .'WHERE matricula_hmac IS NULL ORDER BY colaborador_key LIMIT '.self::TAMANHO_BLOCO.' FOR UPDATE',
                );
                foreach ($linhas as $linha) {
                    [$cifrado, $indice] = $this->proteger($cifra, (string) $linha->matricula);
                    $existente = DB::selectOne(
                        'SELECT colaborador_key FROM dw.dim_colaborador WHERE matricula_hmac = ? AND colaborador_key <> ?',
                        [$indice, $linha->colaborador_key],
                    );
                    if ($existente === null) {
                        DB::update(
                            'UPDATE dw.dim_colaborador SET matricula = ?, matricula_hmac = ? WHERE colaborador_key = ?',
                            [$cifrado, $indice, $linha->colaborador_key],
                        );

                        continue;
                    }

                    DB::update(
                        'UPDATE dw.fato_item_chamado SET colaborador_key = ? WHERE colaborador_key = ?',
                        [$existente->colaborador_key, $linha->colaborador_key],
                    );
                    DB::update(
                        'UPDATE dw.dim_colaborador SET celula = coalesce(celula, ?) WHERE colaborador_key = ?',
                        [$linha->celula, $existente->colaborador_key],
                    );
                    DB::delete('DELETE FROM dw.dim_colaborador WHERE colaborador_key = ?', [$linha->colaborador_key]);
                }

                return count($linhas);
            });
        } while ($migradas > 0);
    }

    private function decifrarColaboradores(CifraDeCampo $cifra): void
    {
        DB::transaction(function () use ($cifra): void {
            foreach (DB::select('SELECT colaborador_key, matricula FROM dw.dim_colaborador ORDER BY colaborador_key') as $linha) {
                DB::update(
                    'UPDATE dw.dim_colaborador SET matricula = ? WHERE colaborador_key = ?',
                    [$this->revelar($cifra, (string) $linha->matricula), $linha->colaborador_key],
                );
            }
        });
    }

    private function cifrarOutbox(CifraDeCampo $cifra): void
    {
        $this->reescreverPayloads(
            self::CAMINHO_MATRICULA_NO_PAYLOAD,
            function (array $item) use ($cifra): array {
                if (! is_string($item['matricula'] ?? null)) {
                    return $item;
                }
                [$cifrado, $indice] = $this->proteger($cifra, $item['matricula']);
                unset($item['matricula']);
                $item['matricula_cifrada'] = $cifrado;
                $item['matricula_hmac'] = $indice;

                return $item;
            },
        );
    }

    private function decifrarOutbox(CifraDeCampo $cifra): void
    {
        $this->reescreverPayloads(
            self::CAMINHO_MATRICULA_CIFRADA_NO_PAYLOAD,
            function (array $item) use ($cifra): array {
                if (! is_string($item['matricula_cifrada'] ?? null)) {
                    return $item;
                }
                $item['matricula'] = $cifra->decifrar($item['matricula_cifrada']);
                unset($item['matricula_cifrada'], $item['matricula_hmac']);

                return $item;
            },
        );
    }

    /**
     * Reescreve os itens dos payloads de LoteRegistrado que casam com o caminho JSON, em blocos paginados por id.
     *
     * @param  callable(array<string, mixed>): array<string, mixed>  $transformar
     */
    private function reescreverPayloads(string $caminho, callable $transformar): void
    {
        $ultimoId = '00000000-0000-0000-0000-000000000000';
        do {
            $linhas = DB::select(
                "SELECT id, payload FROM outbox_events WHERE id > ?::uuid AND type = 'LoteRegistrado' "
                .'AND jsonb_path_exists(payload, ?::jsonpath) ORDER BY id LIMIT '.self::TAMANHO_BLOCO,
                [$ultimoId, $caminho],
            );
            DB::transaction(function () use ($linhas, $transformar): void {
                foreach ($linhas as $linha) {
                    $payload = json_decode((string) $linha->payload, true, flags: JSON_THROW_ON_ERROR);
                    if (! is_array($payload) || ! is_array($payload['itens'] ?? null)) {
                        continue;
                    }
                    $payload['itens'] = array_map(
                        static fn (mixed $item): mixed => is_array($item) ? $transformar($item) : $item,
                        $payload['itens'],
                    );
                    DB::update(
                        'UPDATE outbox_events SET payload = ?::jsonb WHERE id = ?::uuid',
                        [json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), $linha->id],
                    );
                }
            });
            if ($linhas !== []) {
                $ultimoId = (string) $linhas[array_key_last($linhas)]->id;
            }
        } while (count($linhas) === self::TAMANHO_BLOCO);
    }
};
