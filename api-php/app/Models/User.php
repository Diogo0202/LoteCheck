<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Auth\Papel;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;

/**
 * @property int $id
 * @property string $nome
 * @property string $email
 * @property Papel $papel
 * @property string|null $totp_segredo
 * @property int|null $totp_ultimo_passo
 * @property int $segundo_fator_versao
 * @property string|null $ativacao_hash
 * @property Carbon|null $ativacao_expira_em
 * @property list<string>|null $recuperacao_hashes
 */
#[Fillable(['nome', 'email', 'password', 'papel'])]
#[Hidden(['password', 'remember_token', 'totp_segredo', 'totp_ultimo_passo', 'segundo_fator_versao', 'ativacao_hash', 'ativacao_expira_em', 'recuperacao_hashes'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected $attributes = ['segundo_fator_versao' => 0];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'papel' => Papel::class,
            'totp_segredo' => 'encrypted',
            'totp_ultimo_passo' => 'integer',
            'segundo_fator_versao' => 'integer',
            'ativacao_expira_em' => 'datetime',
            'recuperacao_hashes' => 'array',
        ];
    }
}
