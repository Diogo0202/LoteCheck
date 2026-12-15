<?php

declare(strict_types=1);

use App\Infrastructure\Protecao\CifraDeCampo;
use App\Models\User;
use Illuminate\Support\Facades\DB;

it('preenche as novas chaves dos fatos projetados antes da migration', function (): void {
    $migration = require database_path('migrations/2026_12_14_000006_completar_modelo_dimensional.php');
    $cifrarMatricula = require database_path('migrations/2026_12_14_000007_cifrar_matricula.php');
    $cifrarMatricula->down();
    $migration->down();

    $agora = now();
    $autor = User::factory()->create(['nome' => 'Lúcia']);
    $supervisorId = DB::table('supervisores')->insertGetId(['nome' => 'Ana', 'created_at' => $agora, 'updated_at' => $agora]);
    $atividadeId = DB::table('catalogo_atividades')->insertGetId(['nome' => 'Pausa', 'created_at' => $agora, 'updated_at' => $agora]);
    $motivoRecusaId = DB::table('motivos_recusa')->insertGetId(['descricao' => 'Pausa não batida', 'created_at' => $agora, 'updated_at' => $agora]);
    $loteId = DB::table('lotes_chamados')->insertGetId([
        'codigo_id_chamado' => 'CH-LEGADO',
        'supervisor_id' => $supervisorId,
        'data_registro' => '2026-12-06 01:30:00+00',
        'criado_por' => $autor->id,
    ]);
    $itens = [];
    foreach ([['123', null, ' Pausa  longa'], ['123', 'Célula A', 'pausa longa'], ['456', 'Célula B', null]] as [$matricula, $celula, $motivo]) {
        $itens[] = DB::table('itens_chamado')->insertGetId([
            'lote_id' => $loteId,
            'matricula' => $matricula,
            'celula' => $celula,
            'data_atividade' => '2026-12-04',
            'atividade_id' => $atividadeId,
            'motivo_ajuste' => $motivo,
        ]);
    }

    $supervisorKey = DB::table('dw.dim_supervisor')->insertGetId(['supervisor_id' => $supervisorId, 'nome' => 'Ana'], 'supervisor_key');
    $atividadeKey = DB::table('dw.dim_atividade')->insertGetId(['atividade_id' => $atividadeId, 'nome' => 'Pausa'], 'atividade_key');
    $motivoKey = DB::table('dw.dim_motivo_recusa')->insertGetId(['motivo_recusa_id' => $motivoRecusaId, 'descricao' => 'Pausa não batida'], 'motivo_key');
    foreach ($itens as $itemId) {
        DB::table('dw.fato_item_chamado')->insert([
            'item_id' => $itemId,
            'lote_codigo' => 'CH-LEGADO',
            'data_key' => 20261204,
            'supervisor_key' => $supervisorKey,
            'atividade_key' => $atividadeKey,
            'realizado' => true,
            'versao' => 1,
            'duracao_min' => 10,
            'flag_menor_5min' => false,
        ]);
    }
    DB::table('dw.fato_status_evento')->insert([
        'event_id' => 'b158cb6e-a5c2-4c3e-93cc-fffd3135d101',
        'item_id' => $itens[2],
        'versao' => 2,
        'realizado' => false,
        'motivo_key' => $motivoKey,
        'autor_id' => $autor->id,
        'ocorrido_em' => '2026-12-07 02:00:00+00',
    ]);

    $migration->up();
    $cifrarMatricula->up();

    $fatos = DB::table('dw.fato_item_chamado as f')
        ->join('dw.dim_colaborador as c', 'c.colaborador_key', '=', 'f.colaborador_key')
        ->join('dw.dim_usuario as u', 'u.usuario_key', '=', 'f.autor_key')
        ->leftJoin('dw.dim_motivo_ajuste as m', 'm.motivo_ajuste_key', '=', 'f.motivo_ajuste_key')
        ->orderBy('f.item_id')
        ->get(['f.data_registro_key', 'c.matricula', 'c.celula', 'm.descricao', 'u.usuario_id']);
    $status = DB::table('dw.fato_status_evento as s')
        ->join('dw.dim_usuario as u', 'u.usuario_key', '=', 's.autor_key')
        ->first(['s.data_key', 'u.usuario_id']);

    expect($fatos)->toHaveCount(3)
        ->and($fatos->pluck('data_registro_key')->map(fn ($v) => (int) $v)->unique()->all())->toBe([20261205])
        ->and($fatos->pluck('matricula')->map(fn ($m) => app(CifraDeCampo::class)->decifrar($m))->all())->toBe(['123', '123', '456'])
        ->and($fatos->pluck('celula')->all())->toBe(['Célula A', 'Célula A', 'Célula B'])
        ->and($fatos->pluck('descricao')->all())->toBe(['Pausa longa', 'Pausa longa', null])
        ->and($fatos->pluck('usuario_id')->map(fn ($v) => (int) $v)->unique()->all())->toBe([$autor->id])
        ->and((int) $status->data_key)->toBe(20261206)
        ->and((int) $status->usuario_id)->toBe($autor->id)
        ->and((int) DB::table('dw.dim_data')->where('data_key', 20261205)->value('trimestre'))->toBe(4);
});
