<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Application\Contracts\FabricaDeLote;
use App\Application\Contracts\TransactionManager;
use App\Application\DTO\RegistrarLoteInput;
use App\Domain\Auth\Clock;
use App\Domain\Events\LoteRegistrado;
use App\Domain\Exceptions\LoteDuplicadoException;
use App\Domain\Lote\LoteChamado;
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
    ) {}

    public function executar(RegistrarLoteInput $input, int $autorId): LoteChamado
    {
        $agora = $this->clock->agora();
        $novo = $this->fabrica->fromInput($input, $autorId, $agora);

        return $this->transacao->executar(function () use ($novo, $agora): LoteChamado {
            if ($this->lotes->existeCodigo($novo->codigo)) {
                throw new LoteDuplicadoException("O chamado {$novo->codigo->valor()} já foi registrado.");
            }

            $salvo = $this->lotes->salvar($novo);
            $this->eventos->publicar(LoteRegistrado::fromLote($salvo, $agora));

            return $salvo;
        });
    }
}
