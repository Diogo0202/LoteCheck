<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Application\Contracts\FabricaDeLote;
use App\Application\Contracts\TransactionManager;
use App\Application\DTO\RegistrarLoteInput;
use App\Domain\Auth\Clock;
use App\Domain\Events\LoteRegistrado;
use App\Domain\Exceptions\LoteDuplicadoException;
use App\Domain\Lote\CodigoChamado;
use App\Domain\Lote\LoteChamado;
use App\Domain\Repositories\CatalogoRepository;
use App\Domain\Repositories\EventPublisher;
use App\Domain\Repositories\LoteRepository;

final readonly class RegistrarLote
{
    public function __construct(
        private LoteRepository $lotes,
        private EventPublisher $eventos,
        private Clock $clock,
        private TransactionManager $transacao,
        private FabricaDeLote $fabrica,
        private CatalogoRepository $catalogos,
    ) {}

    public function executar(RegistrarLoteInput $input, int $autorId): LoteChamado
    {
        $agora = $this->clock->agora();
        $codigo = CodigoChamado::de($input->codigo);

        return $this->transacao->executar(function () use ($input, $codigo, $autorId, $agora): LoteChamado {
            if ($this->lotes->existeCodigo($codigo)) {
                throw new LoteDuplicadoException("O chamado {$codigo->valor()} já foi registrado.");
            }

            if (is_string($input->supervisor)) {
                $id = $this->catalogos->obterOuCriarSupervisor($input->supervisor);
                $input = new RegistrarLoteInput($input->codigo, $id, $input->itens, $input->nomePlanilha);
            }
            $novo = $this->fabrica->fromInput($input, $autorId, $agora);
            $salvo = $this->lotes->salvar($novo);
            $this->eventos->publicar(LoteRegistrado::fromLote($salvo, $agora));

            return $salvo;
        });
    }
}
