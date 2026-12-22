<?php

declare(strict_types=1);

namespace App\Domain\Lote;

use App\Domain\Exceptions\MotivoObrigatorioException;
use App\Domain\Exceptions\ValorInvalidoException;
use DateTimeImmutable;

/**
 * Item imutável (padrão Prototype): mudanças de status geram nova instância com versao+1.
 * Regra "auditoria por exceção": todo item nasce realizado=true, versao=1.
 */
final readonly class ItemChamado
{
    private function __construct(
        public ?int $id,
        public ?int $linhaPlanilha,
        public string $matricula,
        public ?string $celula,
        public DateTimeImmutable $dataAtividade,
        public ?Intervalo $intervalo,
        public ?int $atividadeId,
        public ?string $motivoAjuste,
        public bool $realizado,
        public ?int $motivoRecusaId,
        public ?string $observacao,
        public int $versao,
    ) {
        if (trim($matricula) === '') {
            throw new ValorInvalidoException('A matrícula não pode ser vazia.');
        }
    }

    public static function novo(
        ?int $linhaPlanilha,
        string $matricula,
        ?string $celula,
        DateTimeImmutable $dataAtividade,
        ?Intervalo $intervalo,
        ?int $atividadeId,
        ?string $motivoAjuste = null,
    ): self {
        return new self(
            null,
            $linhaPlanilha,
            trim($matricula),
            $celula,
            $dataAtividade,
            $intervalo,
            $atividadeId,
            $motivoAjuste,
            true,
            null,
            null,
            1,
        );
    }

    /**
     * Reidrata um item já persistido, validando as invariantes do banco.
     */
    public static function reconstituir(
        int $id,
        ?int $linhaPlanilha,
        string $matricula,
        ?string $celula,
        DateTimeImmutable $dataAtividade,
        ?Intervalo $intervalo,
        ?int $atividadeId,
        ?string $motivoAjuste,
        bool $realizado,
        ?int $motivoRecusaId,
        ?string $observacao,
        int $versao,
    ): self {
        if ($versao < 1) {
            throw new ValorInvalidoException('A versão do item deve ser >= 1.');
        }

        if (! $realizado && $motivoRecusaId === null) {
            throw new ValorInvalidoException('Item recusado exige motivo de recusa.');
        }

        if ($realizado && ($motivoRecusaId !== null || $observacao !== null)) {
            throw new ValorInvalidoException('Item realizado não pode ter motivo de recusa nem observação.');
        }

        return new self(
            $id,
            $linhaPlanilha,
            $matricula,
            $celula,
            $dataAtividade,
            $intervalo,
            $atividadeId,
            $motivoAjuste,
            $realizado,
            $motivoRecusaId,
            $observacao,
            $versao,
        );
    }

    public function cloneComStatus(bool $realizado, ?int $motivoRecusaId, ?string $observacao): self
    {
        if (! $realizado && $motivoRecusaId === null) {
            throw new MotivoObrigatorioException('Informe o motivo da recusa.');
        }

        return new self(
            $this->id,
            $this->linhaPlanilha,
            $this->matricula,
            $this->celula,
            $this->dataAtividade,
            $this->intervalo,
            $this->atividadeId,
            $this->motivoAjuste,
            $realizado,
            $realizado ? null : $motivoRecusaId,
            $realizado ? null : $observacao,
            $this->versao + 1,
        );
    }

    public function recusar(?int $motivoRecusaId, ?string $observacao = null): self
    {
        return $this->cloneComStatus(false, $motivoRecusaId, $observacao);
    }

    public function reabrir(): self
    {
        return $this->cloneComStatus(true, null, null);
    }

    public function status(): StatusItem
    {
        return $this->realizado ? StatusItem::Realizado : StatusItem::Recusado;
    }

    public function comId(int $id): self
    {
        return new self(
            $id,
            $this->linhaPlanilha,
            $this->matricula,
            $this->celula,
            $this->dataAtividade,
            $this->intervalo,
            $this->atividadeId,
            $this->motivoAjuste,
            $this->realizado,
            $this->motivoRecusaId,
            $this->observacao,
            $this->versao,
        );
    }
}
