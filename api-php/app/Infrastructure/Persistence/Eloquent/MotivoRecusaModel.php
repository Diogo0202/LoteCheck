<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent;

use Illuminate\Database\Eloquent\Model;

class MotivoRecusaModel extends Model
{
    protected $table = 'motivos_recusa';

    /** @var list<string> */
    protected $fillable = ['descricao'];
}
