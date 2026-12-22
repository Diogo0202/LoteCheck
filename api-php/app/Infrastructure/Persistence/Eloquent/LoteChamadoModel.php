<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LoteChamadoModel extends Model
{
    protected $table = 'lotes_chamados';

    /** @var list<string> */
    protected $fillable = ['codigo_id_chamado', 'supervisor_id', 'data_registro', 'criado_por', 'nome_planilha'];

    protected $casts = ['data_registro' => 'datetime'];

    /** @return HasMany<ItemChamadoModel, $this> */
    public function itens(): HasMany
    {
        return $this->hasMany(ItemChamadoModel::class, 'lote_id');
    }

    /** @return BelongsTo<SupervisorModel, $this> */
    public function supervisor(): BelongsTo
    {
        return $this->belongsTo(SupervisorModel::class, 'supervisor_id');
    }

    /** @return BelongsTo<User, $this> */
    public function criador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'criado_por');
    }
}
