<?php

declare(strict_types=1);

namespace App\Infrastructure\Projections;

use App\Domain\Auth\Clock;
use App\Domain\Events\DomainEvent;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class FatoItemProjector
{
    public function __construct(private readonly DimensaoSync $dimensoes) {}

    public function projetar(DomainEvent $evento): void
    {
        match ($evento->type()) {
            'LoteRegistrado' => $this->projetarLote($evento),
            'ItemRecusado', 'ItemReaberto' => $this->projetarStatus($evento),
            default => throw new InvalidArgumentException("Tipo de evento não suportado: {$evento->type()}"),
        };
    }

    private function projetarLote(DomainEvent $evento): void
    {
        $payload = $evento->payload();
        $itens = $this->lista($payload, 'itens');
        $ids = [];
        foreach ($itens as $item) {
            $ids[] = $this->inteiro($item, 'item_id');
        }
        sort($ids, SORT_NUMERIC);

        DB::transaction(function () use ($evento, $payload, $itens, $ids): void {
            if (! $this->registrarProcessamento($evento)) {
                return;
            }

            $this->bloquearItens($ids);
            $supervisorKey = $this->dimensoes->sincronizarSupervisor($this->inteiro($payload, 'supervisor_id'));
            $autorKey = $this->dimensoes->sincronizarUsuario($this->inteiro($payload, 'autor_id'));
            $dataRegistroKey = $this->dimensoes->sincronizarData(
                $this->dataLocal($this->instante($payload, 'data_registro')),
            );
            $loteCodigo = $this->texto($payload, 'codigo');

            foreach ($itens as $item) {
                $itemId = $this->inteiro($item, 'item_id');
                $dataKey = $this->dimensoes->sincronizarData($this->texto($item, 'data_atividade'));
                $atividadeId = $this->inteiroOuNulo($item, 'atividade_id');
                $atividadeKey = $atividadeId === null ? null : $this->dimensoes->sincronizarAtividade($atividadeId);
                // Eventos gravados antes de o payload incluir matrícula e motivo do ajuste continuam válidos.
                $colaboradorKey = $this->sincronizarColaboradorDoItem($item);
                $motivoAjusteKey = $this->dimensoes->sincronizarMotivoAjuste($this->textoOuNulo($item, 'motivo_ajuste'));
                $versaoInicial = $this->inteiro($item, 'versao');
                $estadoMaisRecente = DB::selectOne(<<<'SQL'
                    SELECT versao, realizado, motivo_key
                    FROM dw.fato_status_evento
                    WHERE item_id = ?
                    ORDER BY versao DESC, ocorrido_em DESC, event_id DESC
                    LIMIT 1
                SQL, [$itemId]);

                $versao = $versaoInicial;
                $realizado = $this->booleano($item, 'realizado');
                $motivoKey = null;
                if ($estadoMaisRecente !== null && (int) $estadoMaisRecente->versao > $versaoInicial) {
                    $versao = (int) $estadoMaisRecente->versao;
                    $realizado = (bool) $estadoMaisRecente->realizado;
                    $motivoKey = $estadoMaisRecente->motivo_key === null ? null : (int) $estadoMaisRecente->motivo_key;
                }

                DB::statement(<<<'SQL'
                    INSERT INTO dw.fato_item_chamado
                        (item_id, lote_codigo, data_key, data_registro_key, supervisor_key, atividade_key, colaborador_key,
                         motivo_ajuste_key, autor_key, motivo_key, realizado, versao, duracao_min, flag_menor_5min)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ON CONFLICT (item_id) DO UPDATE SET
                        lote_codigo = EXCLUDED.lote_codigo,
                        data_key = EXCLUDED.data_key,
                        data_registro_key = EXCLUDED.data_registro_key,
                        supervisor_key = EXCLUDED.supervisor_key,
                        colaborador_key = EXCLUDED.colaborador_key,
                        motivo_ajuste_key = EXCLUDED.motivo_ajuste_key,
                        autor_key = EXCLUDED.autor_key,
                        atividade_key = EXCLUDED.atividade_key,
                        motivo_key = EXCLUDED.motivo_key,
                        realizado = EXCLUDED.realizado,
                        versao = EXCLUDED.versao,
                        duracao_min = EXCLUDED.duracao_min,
                        flag_menor_5min = EXCLUDED.flag_menor_5min
                    WHERE dw.fato_item_chamado.versao < EXCLUDED.versao
                        -- Corrige um fato legado sem colaborador apenas se a origem confirmar o lote.
                        OR (
                            dw.fato_item_chamado.versao = EXCLUDED.versao
                            AND dw.fato_item_chamado.colaborador_key IS NULL
                            AND EXCLUDED.colaborador_key IS NOT NULL
                            AND dw.fato_item_chamado.lote_codigo <> EXCLUDED.lote_codigo
                            AND EXISTS (
                                SELECT 1
                                FROM public.itens_chamado i
                                JOIN public.lotes_chamados l ON l.id = i.lote_id
                                WHERE i.id = EXCLUDED.item_id AND l.codigo_id_chamado = EXCLUDED.lote_codigo
                            )
                        )
                SQL, [
                    $itemId,
                    $loteCodigo,
                    $dataKey,
                    $dataRegistroKey,
                    $supervisorKey,
                    $atividadeKey,
                    $colaboradorKey,
                    $motivoAjusteKey,
                    $autorKey,
                    $motivoKey,
                    $realizado,
                    $versao,
                    $this->inteiroOuNulo($item, 'duracao_min'),
                    $this->booleano($item, 'flag_menor_5min'),
                ]);
            }
        });
    }

    /**
     * A matrícula chega cifrada, com o índice HMAC; o texto claro nunca entra no DW.
     *
     * @param  array<string, mixed>  $item
     */
    private function sincronizarColaboradorDoItem(array $item): ?int
    {
        if (array_key_exists('matricula', $item)) {
            throw new InvalidArgumentException(
                'Payload inválido: matrícula em claro não é aceita; reexecute a migration cifrar_matricula.',
            );
        }

        $cifrada = $this->textoOuNulo($item, 'matricula_cifrada');
        $indice = $this->textoOuNulo($item, 'matricula_hmac');
        if ($cifrada === null && $indice === null) {
            return null;
        }
        if ($cifrada === null || $indice === null) {
            throw new InvalidArgumentException('Payload inválido: matricula_cifrada e matricula_hmac devem vir juntas.');
        }

        return $this->dimensoes->sincronizarColaborador($cifrada, $indice, $this->textoOuNulo($item, 'celula'));
    }

    private function projetarStatus(DomainEvent $evento): void
    {
        $payload = $evento->payload();
        $itemId = $this->inteiro($payload, 'item_id');
        $versao = $this->inteiro($payload, 'versao');
        $realizado = $this->booleano($payload, 'realizado');
        $motivoId = $payload['motivo_recusa_id'] ?? null;
        if ($motivoId !== null && ! is_int($motivoId)) {
            throw new InvalidArgumentException('motivo_recusa_id deve ser inteiro ou null.');
        }

        DB::transaction(function () use ($evento, $itemId, $versao, $realizado, $motivoId): void {
            if (! $this->registrarProcessamento($evento)) {
                return;
            }

            $this->bloquearItens([$itemId]);
            $motivoKey = $motivoId === null ? null : $this->dimensoes->sincronizarMotivo($motivoId);
            $dataKey = $this->dimensoes->sincronizarData($this->dataLocal($evento->occurredAt()));
            $autorKey = $this->dimensoes->sincronizarUsuario($evento->autorId());

            DB::statement(<<<'SQL'
                INSERT INTO dw.fato_status_evento
                    (event_id, item_id, versao, realizado, motivo_key, data_key, autor_key, autor_id, ocorrido_em)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                ON CONFLICT (event_id) DO NOTHING
            SQL, [
                $evento->eventId(),
                $itemId,
                $versao,
                $realizado,
                $motivoKey,
                $dataKey,
                $autorKey,
                $evento->autorId(),
                $evento->occurredAt(),
            ]);

            DB::statement(<<<'SQL'
                UPDATE dw.fato_item_chamado
                SET realizado = ?, motivo_key = ?, versao = ?
                WHERE item_id = ? AND versao < ?
            SQL, [$realizado, $motivoKey, $versao, $itemId, $versao]);
        });
    }

    private function registrarProcessamento(DomainEvent $evento): bool
    {
        $result = DB::selectOne(<<<'SQL'
            INSERT INTO dw.processed_events (event_id)
            VALUES (?)
            ON CONFLICT (event_id) DO NOTHING
            RETURNING event_id
        SQL, [$evento->eventId()]);

        return $result !== null;
    }

    /** @param list<int> $ids */
    private function bloquearItens(array $ids): void
    {
        foreach (array_unique($ids) as $id) {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ["lotecheck:item:{$id}"]);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<array<string, mixed>>
     */
    private function lista(array $payload, string $chave): array
    {
        $value = $payload[$chave] ?? null;
        if (! is_array($value) || ! array_is_list($value)) {
            throw new InvalidArgumentException("Payload inválido: {$chave} deve ser uma lista.");
        }
        foreach ($value as $item) {
            if (! is_array($item)) {
                throw new InvalidArgumentException("Payload inválido: cada elemento de {$chave} deve ser um objeto.");
            }
        }

        return $value;
    }

    /** @param array<string,mixed> $payload */
    private function inteiro(array $payload, string $chave): int
    {
        $value = $payload[$chave] ?? null;
        if (! is_int($value)) {
            throw new InvalidArgumentException("Payload inválido: {$chave} deve ser inteiro.");
        }

        return $value;
    }

    /** @param array<string,mixed> $payload */
    private function inteiroOuNulo(array $payload, string $chave): ?int
    {
        return array_key_exists($chave, $payload) && $payload[$chave] === null
            ? null
            : $this->inteiro($payload, $chave);
    }

    /** @param array<string,mixed> $payload */
    private function texto(array $payload, string $chave): string
    {
        $value = $payload[$chave] ?? null;
        if (! is_string($value) || $value === '') {
            throw new InvalidArgumentException("Payload inválido: {$chave} deve ser texto não vazio.");
        }

        return $value;
    }

    /** @param array<string,mixed> $payload */
    private function textoOuNulo(array $payload, string $chave): ?string
    {
        $value = $payload[$chave] ?? null;
        if ($value !== null && ! is_string($value)) {
            throw new InvalidArgumentException("Payload inválido: {$chave} deve ser texto ou null.");
        }

        return $value === null || trim($value) === '' ? null : $value;
    }

    /** @param array<string,mixed> $payload */
    private function instante(array $payload, string $chave): DateTimeImmutable
    {
        $texto = $this->texto($payload, $chave);
        $instante = DateTimeImmutable::createFromFormat(DateTimeInterface::ATOM, $texto);
        if ($instante === false) {
            throw new InvalidArgumentException("Payload inválido: {$chave} deve estar no formato ATOM.");
        }

        return $instante;
    }

    /**
     * Converte o instante para a data do calendário local usada pelas dimensões.
     */
    private function dataLocal(DateTimeImmutable $instante): string
    {
        return $instante->setTimezone(new DateTimeZone(Clock::FUSO))->format('Y-m-d');
    }

    /** @param array<string,mixed> $payload */
    private function booleano(array $payload, string $chave): bool
    {
        $value = $payload[$chave] ?? null;
        if (! is_bool($value)) {
            throw new InvalidArgumentException("Payload inválido: {$chave} deve ser booleano.");
        }

        return $value;
    }
}
