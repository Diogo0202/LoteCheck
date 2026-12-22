<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Auth\Papel;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $this->semear('Analista', Papel::Analista, 'SEED_ANALISTA_EMAIL', 'SEED_ANALISTA_PASSWORD', 'analista@lotecheck.test');
        $this->semear('Gestor', Papel::Gestor, 'SEED_GESTOR_EMAIL', 'SEED_GESTOR_PASSWORD', 'gestor@lotecheck.test');
    }

    private function semear(string $nome, Papel $papel, string $envEmail, string $envSenha, string $emailDev): void
    {
        $email = env($envEmail);
        $senha = env($envSenha);

        if (! $email || ! $senha) {
            // Fallback apenas para desenvolvimento/teste; nunca em produção.
            if (! app()->environment(['local', 'testing'])) {
                throw new RuntimeException("Defina {$envEmail} e {$envSenha} para semear usuários neste ambiente.");
            }
            $email = $email ?: $emailDev;
            $senha = $senha ?: 'senha-dev-'.$papel->value;
        }

        User::query()->updateOrCreate(
            ['email' => $email],
            ['nome' => $nome, 'papel' => $papel, 'password' => $senha],
        );
    }
}
