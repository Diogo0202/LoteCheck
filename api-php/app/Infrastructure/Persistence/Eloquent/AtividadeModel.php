<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent;

use Illuminate\Database\Eloquent\Model;

class AtividadeModel extends Model
{
    protected $table = 'catalogo_atividades';

    /** @var list<string> */
    protected $fillable = ['nome'];
}
