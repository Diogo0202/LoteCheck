<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SupervisorModel extends Model
{
    protected $table = 'supervisores';

    /** @var list<string> */
    protected $fillable = ['nome', 'ativo'];

    protected $casts = ['ativo' => 'boolean'];

    /** @return HasMany<LoteChamadoModel, $this> */
    public function lotes(): HasMany
    {
        return $this->hasMany(LoteChamadoModel::class, 'supervisor_id');
    }
}
