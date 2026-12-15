<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\Repositories\CatalogoRepository;
use App\Infrastructure\Cache\CatalogoCache;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class PgCatalogoRepository implements CatalogoRepository
{
    public function __construct(private readonly CatalogoCache $cache) {}

    public function atividades(): array
    {
        return $this->mapa('catalogo_atividades', 'nome');
    }

    public function motivos(): array
    {
        return $this->mapa('motivos_recusa', 'descricao');
    }

    public function supervisores(): array
    {
        return $this->mapa('supervisores', 'nome', ativosApenas: true);
    }

    public function atividadeIdPorNome(string $nome): ?int
    {
        return $this->idOuNulo(
            DB::table('catalogo_atividades')->whereRaw('nome_normalizado = public.normalizar_texto(?)', [$nome]),
        );
    }

    public function supervisorIdPorNome(string $nome): ?int
    {
        return $this->idOuNulo(
            DB::table('supervisores')->whereRaw('nome_normalizado = public.normalizar_texto(?)', [$nome]),
        );
    }

    public function obterOuCriarSupervisor(string $nome): int
    {
        $existente = $this->supervisorIdPorNome($nome);
        if ($existente !== null) {
            return $existente;
        }

        $agora = now();
        $inseridos = DB::table('supervisores')->insertOrIgnore([
            'nome' => $nome,
            'created_at' => $agora,
            'updated_at' => $agora,
        ]);
        if ($inseridos > 0) {
            DB::afterCommit($this->cache->invalidar(...));
        }

        return $this->supervisorIdPorNome($nome)
            ?? throw new RuntimeException('Não foi possível registrar o supervisor.');
    }

    public function motivoExiste(int $id): bool
    {
        return DB::table('motivos_recusa')->where('id', $id)->exists();
    }

    /** @return array<int, string> */
    private function mapa(string $tabela, string $coluna, bool $ativosApenas = false): array
    {
        $consulta = DB::table($tabela)->orderBy($coluna)->orderBy('id');

        if ($ativosApenas) {
            $consulta->where('ativo', true);
        }

        $mapa = [];
        foreach ($consulta->get(['id', $coluna]) as $linha) {
            $mapa[(int) $linha->id] = (string) $linha->{$coluna};
        }

        return $mapa;
    }

    private function idOuNulo(Builder $consulta): ?int
    {
        $id = $consulta->value('id');

        return $id === null ? null : (int) $id;
    }
}
