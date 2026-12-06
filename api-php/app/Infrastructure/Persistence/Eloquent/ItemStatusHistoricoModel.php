<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ItemStatusHistoricoModel extends Model
{
    protected $table = 'item_status_historico';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'item_id', 'versao', 'realizado_anterior', 'realizado_novo',
        'motivo_recusa_id', 'observacao', 'autor_id', 'ocorrido_em',
    ];

    protected $casts = [
        'realizado_anterior' => 'boolean',
        'realizado_novo' => 'boolean',
        'ocorrido_em' => 'datetime',
    ];

    /** @return BelongsTo<ItemChamadoModel, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(ItemChamadoModel::class, 'item_id');
    }
}
