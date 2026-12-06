<?php

declare(strict_types=1);

namespace App\Infrastructure\Factories;

use App\Infrastructure\Persistence\Eloquent\LoteChamadoModel;
use PhpOffice\PhpSpreadsheet\Writer\IWriter;

interface ExportFactory
{
    public function criar(LoteChamadoModel $lote): IWriter;
}
