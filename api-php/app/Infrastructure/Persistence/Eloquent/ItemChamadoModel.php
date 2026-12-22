<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent;

use App\Infrastructure\Protecao\MatriculaCifrada;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ItemChamadoModel extends Model
{
    protected $table = 'itens_chamado';

    /** @var list<string> */
    protected $fillable = [
        'lote_id', 'linha_planilha', 'matricula', 'matricula_hmac', 'celula', 'data_atividade',
        'hora_inicio', 'hora_fim', 'atividade_id', 'motivo_ajuste', 'realizado',
        'motivo_recusa_id', 'observacao', 'versao', 'atualizado_por',
    ];

    protected $casts = [
        'matricula' => MatriculaCifrada::class,
        'data_atividade' => 'date:Y-m-d',
        'realizado' => 'boolean',
        'linha_planilha' => 'integer',
        'versao' => 'integer',
    ];

    /** @return BelongsTo<LoteChamadoModel, $this> */
    public function lote(): BelongsTo
    {
        return $this->belongsTo(LoteChamadoModel::class, 'lote_id');
    }

    /** @return BelongsTo<AtividadeModel, $this> */
    public function atividade(): BelongsTo
    {
        return $this->belongsTo(AtividadeModel::class, 'atividade_id');
    }

    /** @return BelongsTo<MotivoRecusaModel, $this> */
    public function motivoRecusa(): BelongsTo
    {
        return $this->belongsTo(MotivoRecusaModel::class, 'motivo_recusa_id');
    }

    /** @return HasMany<ItemStatusHistoricoModel, $this> */
    public function historico(): HasMany
    {
        return $this->hasMany(ItemStatusHistoricoModel::class, 'item_id');
    }
}
