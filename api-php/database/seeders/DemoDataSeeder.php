<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Application\DTO\AlterarStatusInput;
use App\Application\UseCases\AlterarStatusItem;
use App\Application\UseCases\RegistrarLote;
use App\Domain\Auth\Clock;
use App\Domain\Auth\Papel;
use App\Domain\Lote\CodigoChamado;
use App\Domain\Repositories\CatalogoRepository;
use App\Domain\Repositories\LoteRepository;
use App\Models\User;
use Database\Factories\LoteBuilder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class DemoDataSeeder extends Seeder
{
    public function run(
        LoteBuilder $builder,
        CatalogoRepository $catalogos,
        LoteRepository $lotes,
        RegistrarLote $registrar,
        AlterarStatusItem $alterar,
        Clock $clock,
    ): void {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('A carga de demonstração exige um ambiente local ou de teste.');
        }

        $autor = User::query()->where('papel', Papel::Analista->value)->orderBy('id')->first();
        $supervisores = array_keys($catalogos->supervisores());
        $atividades = array_keys($catalogos->atividades());
        $motivos = array_keys($catalogos->motivos());
        if ($autor === null || $supervisores === [] || $atividades === [] || $motivos === []) {
            throw new RuntimeException('Cadastre um analista e carregue os catálogos antes da demonstração.');
        }

        $hoje = $clock->hoje();
        for ($numero = 1; $numero <= 35; $numero++) {
            $entrada = $builder->demonstracao(
                $numero, $supervisores[($numero - 1) % count($supervisores)], $atividades, $hoje,
            );
            if ($lotes->existeCodigo(CodigoChamado::de($entrada->codigo))) {
                continue;
            }

            DB::transaction(function () use ($entrada, $autor, $alterar, $registrar, $motivos, $numero): void {
                $lote = $registrar->executar($entrada, $autor->id);
                foreach ($lote->itens as $indice => $item) {
                    if ($item->id !== null && ($indice + $numero) % (8 + $numero % 9) === 0) {
                        $alterar->executar(new AlterarStatusInput(
                            $item->id, false, $motivos[($indice + $numero) % count($motivos)],
                            'Recusa de demonstração', $item->versao, $autor->id,
                        ));
                    }
                }
            });
        }
    }
}
