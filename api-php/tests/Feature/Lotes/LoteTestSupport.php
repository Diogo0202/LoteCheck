<?php

declare(strict_types=1);

use App\Infrastructure\Persistence\Eloquent\AtividadeModel;
use App\Infrastructure\Persistence\Eloquent\MotivoRecusaModel;
use App\Infrastructure\Persistence\Eloquent\SupervisorModel;
use Database\Seeders\CatalogoSeeder;
use Tests\TestCase;

/**
 * Semeia o catálogo e devolve ids válidos para montar payloads.
 *
 * @return array{supervisor: int, atividade: int, motivo: int}
 */
function semearCatalogo(TestCase $teste): array
{
    $teste->seed(CatalogoSeeder::class);

    return [
        'supervisor' => (int) SupervisorModel::query()->orderBy('id')->value('id'),
        'atividade' => (int) AtividadeModel::query()->orderBy('id')->value('id'),
        'motivo' => (int) MotivoRecusaModel::query()->orderBy('id')->value('id'),
    ];
}

/**
 * @param  array{supervisor: int, atividade: int, motivo: int}  $catalogo
 * @param  array<string, mixed>  $sobrescrever
 * @return array<string, mixed>
 */
function payloadLote(array $catalogo, string $codigo = 'tkt-000001001', int $itens = 2, array $sobrescrever = []): array
{
    $lista = [];
    for ($i = 1; $i <= $itens; $i++) {
        $lista[] = [
            'linha_planilha' => $i + 1,
            'matricula' => '10'.$i,
            'celula' => 'CEL-A',
            'data_atividade' => '2026-11-03',
            'hora_inicio' => '08:00',
            'hora_fim' => $i === 1 ? '08:03' : '09:00',
            'atividade_id' => $catalogo['atividade'],
            'motivo_ajuste' => 'ajuste '.$i,
        ];
    }

    return array_merge([
        'codigo_id_chamado' => $codigo,
        'supervisor_id' => $catalogo['supervisor'],
        'itens' => $lista,
    ], $sobrescrever);
}
