<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Application\Contracts\TransactionManager;
use App\Application\DTO\AlterarStatusInput;
use App\Application\Exceptions\ItemDesatualizadoException;
use App\Domain\Auth\Clock;
use App\Domain\Events\ItemReaberto;
use App\Domain\Events\ItemRecusado;
use App\Domain\Exceptions\ItemNaoEncontradoException;
use App\Domain\Lote\ItemChamado;
use App\Domain\Repositories\EventPublisher;
use App\Domain\Repositories\LoteRepository;

final readonly class AlterarStatusItem
{
    public function __construct(
        private LoteRepository $lotes,
        private EventPublisher $eventos,
        private Clock $clock,
        private TransactionManager $transacao,
    ) {}

    public function executar(AlterarStatusInput $input): ItemChamado
    {
        return $this->transacao->executar(function () use ($input): ItemChamado {
            $atual = $this->lotes->buscarItem($input->itemId)
                ?? throw new ItemNaoEncontradoException('Item não encontrado.');
            $codigo = $this->lotes->codigoDoLoteDoItem($input->itemId)
                ?? throw new ItemNaoEncontradoException('Item não encontrado.');

            $novo = $atual->cloneComStatus($input->realizado, $input->motivoRecusaId, $input->observacao);

            if ($atual->versao !== $input->versaoEsperada
                || ! $this->lotes->atualizarItemSeVersao($novo, $input->versaoEsperada, $input->autorId)) {
                throw new ItemDesatualizadoException($this->versaoVigente($input->itemId, $atual->versao));
            }

            $agora = $this->clock->agora();
            $this->lotes->registrarHistorico($atual, $novo, $input->autorId, $agora);
            $this->eventos->publicar(
                $novo->realizado
                    ? ItemReaberto::fromItem($novo, $codigo, $input->autorId, $agora)
                    : ItemRecusado::fromItem($novo, $codigo, $input->autorId, $agora),
            );

            return $novo;
        });
    }

    private function versaoVigente(int $itemId, int $padrao): int
    {
        $item = $this->lotes->buscarItem($itemId);

        return $item === null ? $padrao : $item->versao;
    }
}
