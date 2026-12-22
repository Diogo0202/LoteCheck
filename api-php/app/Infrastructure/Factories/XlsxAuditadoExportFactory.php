<?php

declare(strict_types=1);

namespace App\Infrastructure\Factories;

use App\Infrastructure\Persistence\Eloquent\ItemChamadoModel;
use App\Infrastructure\Persistence\Eloquent\LoteChamadoModel;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

final class XlsxAuditadoExportFactory implements ExportFactory
{
    private const CABECALHOS = [
        'MATRÍCULA', 'CÉLULA', 'DATA INICIO ATIVIDADE', 'HORA INICIO', 'HORA FIM', 'ATIVIDADE',
        'MOTIVO AJUSTE', 'RESULTADO', 'MOTIVO RECUSA', 'OBSERVAÇÃO', 'VERSÃO', 'CHAMADO', 'SUPERVISOR',
    ];

    public function criar(LoteChamadoModel $lote): Xlsx
    {
        $planilha = new Spreadsheet;
        $aba = $planilha->getActiveSheet();
        $aba->setTitle('Auditoria');
        $aba->fromArray(self::CABECALHOS);
        $aba->getStyle('A1:M1')->getFont()->setBold(true);
        $aba->freezePane('A2');

        $linha = 2;
        $supervisor = (string) $lote->supervisor?->nome;
        foreach ($lote->itens()->with(['atividade', 'motivoRecusa'])->orderBy('id')->lazyById(500) as $item) {
            foreach ($this->campos($item, $lote->codigo_id_chamado, $supervisor) as $indice => $valor) {
                $aba->setCellValueExplicit(
                    [$indice + 1, $linha], $valor, is_int($valor) ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING,
                );
            }
            $linha++;
        }

        $aba->setAutoFilter('A1:M'.($linha - 1));

        return new Xlsx($planilha);
    }

    /** @return list<int|string> */
    private function campos(ItemChamadoModel $item, string $codigo, string $supervisor): array
    {
        return [
            $item->matricula,
            $item->celula ?? '',
            $item->data_atividade->format('d/m/Y'),
            $item->hora_inicio ?? '',
            $item->hora_fim ?? '',
            (string) $item->atividade?->nome,
            $item->motivo_ajuste ?? '',
            $item->realizado ? 'Realizado' : 'Recusado',
            (string) $item->motivoRecusa?->descricao,
            $item->observacao ?? '',
            $item->versao,
            $codigo,
            $supervisor,
        ];
    }
}
