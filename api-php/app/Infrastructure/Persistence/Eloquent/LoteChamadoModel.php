<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent;

use App\Domain\Lote\CodigoChamado;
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

    public static function buscarPorCodigo(CodigoChamado $codigo): ?self
    {
        $valor = $codigo->valor();
        $lote = self::query()->where('codigo_id_chamado', $valor)->first();
        if ($lote === null && preg_match(CodigoChamado::FORMATO_TKT, $valor) === 1) {
            return self::query()->whereRaw('lower(codigo_id_chamado) = ?', [strtolower($valor)])
                ->orderBy('id')->first();
        }

        return $lote;
    }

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
