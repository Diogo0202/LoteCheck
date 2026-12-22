<?php

declare(strict_types=1);

/*
 * Limites da importação de planilhas (POST /api/lotes).
 * Os valores do frontend (NEXT_PUBLIC_IMPORTACAO_*) devem casar com estes.
 */
return [
    // Tamanho máximo do arquivo, em bytes (verificado no navegador).
    'max_bytes' => (int) env('IMPORTACAO_MAX_BYTES', 5242880),

    // Quantidade máxima de itens (linhas de dados) por chamado.
    'max_itens' => (int) env('IMPORTACAO_MAX_ITENS', 5000),

    // Tamanho máximo, em caracteres, do motivo do ajuste.
    'max_texto' => (int) env('IMPORTACAO_MAX_TEXTO', 1000),
];
