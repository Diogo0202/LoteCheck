<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Infrastructure\Persistence\Eloquent\AtividadeModel;
use App\Infrastructure\Persistence\Eloquent\MotivoRecusaModel;
use App\Infrastructure\Persistence\Eloquent\SupervisorModel;
use Illuminate\Database\Seeder;

class CatalogoSeeder extends Seeder
{
    public function run(): void
    {
        $agora = now();

        $atividades = [
            'PROBLEMAS TÉCNICOS', 'ORIENTAÇÃO', 'ATRASO/BH', 'SAÍDA ANTECIPADA',
            'ESQUECIMENTO DE MARCAÇÃO', 'REUNIÃO', 'TREINAMENTO', 'FEEDBACK',
        ];
        AtividadeModel::query()->upsert(
            array_map(fn (string $n) => ['nome' => $n, 'created_at' => $agora, 'updated_at' => $agora], $atividades),
            ['nome'],
            ['updated_at'],
        );

        $motivos = ['INFERIOR A 5 MINUTOS', 'ATRASO EM DMM', 'PAUSA NÃO BATIDA'];
        MotivoRecusaModel::query()->upsert(
            array_map(fn (string $d) => ['descricao' => $d, 'created_at' => $agora, 'updated_at' => $agora], $motivos),
            ['descricao'],
            ['updated_at'],
        );

        $supervisores = ['Supervisor Exemplo A', 'Supervisor Exemplo B', 'Supervisor Exemplo C'];
        SupervisorModel::query()->upsert(
            array_map(fn (string $n) => ['nome' => $n, 'ativo' => true, 'created_at' => $agora, 'updated_at' => $agora], $supervisores),
            ['nome'],
            ['updated_at'],
        );
    }
}
