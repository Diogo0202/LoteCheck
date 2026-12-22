<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\Exceptions\LoteDuplicadoException;
use App\Domain\Lote\CodigoChamado;
use App\Domain\Lote\Intervalo;
use App\Domain\Lote\ItemChamado;
use App\Domain\Lote\LoteChamado;
use App\Domain\Repositories\LoteRepository;
use App\Infrastructure\Persistence\Eloquent\ItemChamadoModel;
use App\Infrastructure\Persistence\Eloquent\ItemStatusHistoricoModel;
use App\Infrastructure\Persistence\Eloquent\LoteChamadoModel;
use App\Infrastructure\Protecao\CifraDeCampo;
use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Database\UniqueConstraintViolationException;

final class EloquentLoteRepository implements LoteRepository
{
    private const FORMATO_TIMESTAMPTZ = 'Y-m-d H:i:sP';

    private const TAMANHO_LOTE_INSERT = 500;

    public function __construct(private readonly CifraDeCampo $cifra) {}

    public function existeCodigo(CodigoChamado $codigo): bool
    {
        if (preg_match(CodigoChamado::FORMATO_TKT, $codigo->valor()) === 1) {
            return LoteChamadoModel::query()->whereRaw('lower(codigo_id_chamado) = ?', [strtolower($codigo->valor())])->exists();
        }

        return LoteChamadoModel::query()->where('codigo_id_chamado', $codigo->valor())->exists();
    }

    public function salvar(LoteChamado $lote): LoteChamado
    {
        $agora = $lote->dataRegistro->format(self::FORMATO_TIMESTAMPTZ);

        try {
            $modelo = LoteChamadoModel::query()->create([
                'codigo_id_chamado' => $lote->codigo->valor(),
                'supervisor_id' => $lote->supervisorId,
                'data_registro' => $agora,
                'criado_por' => $lote->criadoPor,
                'nome_planilha' => $lote->nomePlanilha,
            ]);
        } catch (UniqueConstraintViolationException $e) {
            throw new LoteDuplicadoException("O chamado {$lote->codigo->valor()} já foi registrado.", 0, $e);
        }

        $loteId = (int) $modelo->getKey();
        $linhas = [];
        foreach ($lote->itens as $item) {
            $linhas[] = [
                'lote_id' => $loteId,
                'linha_planilha' => $item->linhaPlanilha,
                'matricula' => $this->cifra->cifrar($item->matricula),
                'matricula_hmac' => $this->cifra->indice($item->matricula),
                'celula' => $item->celula,
                'data_atividade' => $item->dataAtividade->format('Y-m-d'),
                'hora_inicio' => $item->intervalo?->inicio(),
                'hora_fim' => $item->intervalo?->fim(),
                'atividade_id' => $item->atividadeId,
                'motivo_ajuste' => $item->motivoAjuste,
                'realizado' => true,
                'motivo_recusa_id' => null,
                'observacao' => null,
                'versao' => 1,
                'created_at' => $agora,
                'updated_at' => $agora,
            ];
        }

        foreach (array_chunk($linhas, self::TAMANHO_LOTE_INSERT) as $parte) {
            ItemChamadoModel::query()->insert($parte);
        }

        /** @var list<int> $ids */
        $ids = ItemChamadoModel::query()->where('lote_id', $loteId)->orderBy('id')->pluck('id')->map(fn ($id): int => (int) $id)->all();

        return $lote->comIds($loteId, $ids);
    }

    public function buscarPorCodigo(CodigoChamado $codigo): ?LoteChamado
    {
        $modelo = LoteChamadoModel::query()->where('codigo_id_chamado', $codigo->valor())->first();
        if ($modelo === null && preg_match(CodigoChamado::FORMATO_TKT, $codigo->valor()) === 1) {
            $modelo = LoteChamadoModel::query()->whereRaw('lower(codigo_id_chamado) = ?', [strtolower($codigo->valor())])->orderBy('id')->first();
        }
        if ($modelo === null) {
            return null;
        }

        $itens = [];
        /** @var iterable<ItemChamadoModel> $linhas */
        $linhas = ItemChamadoModel::query()->where('lote_id', $modelo->getKey())->orderBy('id')->get();
        foreach ($linhas as $item) {
            $itens[] = $this->hidratar($item);
        }

        return LoteChamado::reconstituir(
            (int) $modelo->getKey(),
            $codigo,
            (int) $modelo->getAttribute('supervisor_id'),
            new DateTimeImmutable((string) $modelo->getRawOriginal('data_registro')),
            (int) $modelo->getAttribute('criado_por'),
            $itens,
            $this->textoOuNulo($modelo->getAttribute('nome_planilha')),
        );
    }

    public function buscarItem(int $itemId): ?ItemChamado
    {
        $modelo = ItemChamadoModel::query()->find($itemId);

        return $modelo === null ? null : $this->hidratar($modelo);
    }

    public function codigoDoLoteDoItem(int $itemId): ?string
    {
        $codigo = LoteChamadoModel::query()
            ->join('itens_chamado', 'itens_chamado.lote_id', '=', 'lotes_chamados.id')
            ->where('itens_chamado.id', $itemId)
            ->value('lotes_chamados.codigo_id_chamado');

        return $codigo === null ? null : (string) $codigo;
    }

    public function atualizarItemSeVersao(ItemChamado $novo, int $versaoEsperada, int $autorId): bool
    {
        if ($novo->id === null) {
            return false;
        }

        $afetadas = ItemChamadoModel::query()
            ->where('id', $novo->id)
            ->where('versao', $versaoEsperada)
            ->update([
                'realizado' => $novo->realizado,
                'motivo_recusa_id' => $novo->motivoRecusaId,
                'observacao' => $novo->observacao,
                'versao' => $novo->versao,
                'atualizado_por' => $autorId,
                'updated_at' => now()->format(self::FORMATO_TIMESTAMPTZ),
            ]);

        return $afetadas === 1;
    }

    public function registrarHistorico(ItemChamado $anterior, ItemChamado $novo, int $autorId, DateTimeImmutable $em): void
    {
        ItemStatusHistoricoModel::query()->create([
            'item_id' => $novo->id,
            'versao' => $novo->versao,
            'realizado_anterior' => $anterior->realizado,
            'realizado_novo' => $novo->realizado,
            'motivo_recusa_id' => $novo->motivoRecusaId,
            'observacao' => $novo->observacao,
            'autor_id' => $autorId,
            'ocorrido_em' => $em->format(DateTimeInterface::ATOM),
        ]);
    }

    private function hidratar(ItemChamadoModel $m): ItemChamado
    {
        $inicio = $this->textoOuNulo($m->getRawOriginal('hora_inicio'));
        $fim = $this->textoOuNulo($m->getRawOriginal('hora_fim'));

        return ItemChamado::reconstituir(
            (int) $m->getKey(),
            $this->inteiroOuNulo($m->getAttribute('linha_planilha')),
            (string) $m->getAttribute('matricula'), // decifrada pelo cast MatriculaCifrada
            $this->textoOuNulo($m->getAttribute('celula')),
            new DateTimeImmutable((string) $m->getRawOriginal('data_atividade')),
            $inicio !== null && $fim !== null ? Intervalo::de($inicio, $fim) : null,
            $this->inteiroOuNulo($m->getAttribute('atividade_id')),
            $this->textoOuNulo($m->getAttribute('motivo_ajuste')),
            (bool) $m->getAttribute('realizado'),
            $this->inteiroOuNulo($m->getAttribute('motivo_recusa_id')),
            $this->textoOuNulo($m->getAttribute('observacao')),
            (int) $m->getAttribute('versao'),
        );
    }

    private function inteiroOuNulo(mixed $valor): ?int
    {
        return $valor === null ? null : (int) $valor;
    }

    private function textoOuNulo(mixed $valor): ?string
    {
        return $valor === null ? null : (string) $valor;
    }
}
