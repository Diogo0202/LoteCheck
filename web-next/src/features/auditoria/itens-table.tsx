"use client";

import { Fragment } from "react";
import { AlertTriangle, RotateCcw, XCircle } from "lucide-react";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { HistoricoItem } from "./item-history";
import type { ItemChamado } from "./types";

function situacao(realizado: boolean) {
  return realizado ? (
    <Badge variant="secondary" className="gap-1 bg-emerald-500/10 text-emerald-800 dark:text-emerald-200">
      Realizado
    </Badge>
  ) : (
    <Badge variant="destructive">Recusado</Badge>
  );
}

function duracaoLabel(item: ItemChamado): string {
  if (item.duracao_min === null) return "Não informada";
  const horas = Math.floor(item.duracao_min / 60);
  const minutos = item.duracao_min % 60;
  return horas ? `${horas}h ${minutos}min` : `${minutos} min`;
}

function horarioLabel(item: ItemChamado): string {
  return item.hora_inicio && item.hora_fim ? `${item.hora_inicio.slice(0, 5)} a ${item.hora_fim.slice(0, 5)}` : "Não informado";
}

type ItensTableProps = {
  itens: ItemChamado[];
  atividadeNome: (id: number | null) => string;
  motivoNome: (id: number | null) => string;
  podeAlterar?: boolean;
  itemEmMutacao?: number | null;
  alteracaoPendente?: boolean;
  aoRecusar?: (item: ItemChamado) => void;
  aoReabrir?: (item: ItemChamado) => void;
};

export function ItensTable({
  itens,
  atividadeNome,
  motivoNome,
  podeAlterar = false,
  itemEmMutacao = null,
  alteracaoPendente = false,
  aoRecusar,
  aoReabrir,
}: ItensTableProps) {
  if (itens.length === 0) {
    return (
      <div className="rounded-xl border border-dashed border-border bg-card px-5 py-10 text-center">
        <p className="font-medium">Este lote não tem itens.</p>
        <p className="mt-1 text-sm text-muted-foreground">Quando as linhas forem importadas, aparecerão aqui.</p>
      </div>
    );
  }

  return (
    <>
      <ul className="space-y-3 sm:hidden" aria-label="Itens do lote">
        {itens.map((item) => {
          const ocupado = alteracaoPendente || itemEmMutacao === item.id;
          return (
            <li key={item.id} className="rounded-xl border border-border bg-card p-4 shadow-sm">
              <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-0">
                  <p className="font-semibold">Matrícula {item.matricula}</p>
                  <p className="text-sm text-muted-foreground">{item.celula || "Célula não informada"}</p>
                </div>
                {situacao(item.realizado)}
              </div>
              <dl className="mt-4 grid grid-cols-2 gap-x-4 gap-y-3 text-sm">
                <div className="col-span-2">
                  <dt className="text-xs text-muted-foreground">Atividade</dt>
                  <dd className="mt-0.5 break-words">{atividadeNome(item.atividade_id)}</dd>
                </div>
                <div>
                  <dt className="text-xs text-muted-foreground">Data</dt>
                  <dd className="mt-0.5">{item.data_atividade}</dd>
                </div>
                <div>
                  <dt className="text-xs text-muted-foreground">Horário</dt>
                  <dd className="mt-0.5">{horarioLabel(item)}</dd>
                </div>
                <div>
                  <dt className="text-xs text-muted-foreground">Duração</dt>
                  <dd className="mt-0.5 inline-flex items-center gap-1">
                    {item.flag_menor_5min && <AlertTriangle aria-label="Abaixo de cinco minutos" className="size-3.5 text-amber-600" />}
                    {duracaoLabel(item)}
                  </dd>
                </div>
                <div>
                  <dt className="text-xs text-muted-foreground">Versão</dt>
                  <dd className="mt-0.5">{item.versao}</dd>
                </div>
                {item.motivo_ajuste && <div className="col-span-2"><dt className="text-xs text-muted-foreground">Motivo da pausa</dt><dd className="mt-0.5 break-words">{item.motivo_ajuste}</dd></div>}
                {!item.realizado && (
                  <>
                    <div className="col-span-2">
                      <dt className="text-xs text-muted-foreground">Motivo da recusa</dt>
                      <dd className="mt-0.5">{motivoNome(item.motivo_recusa_id)}</dd>
                    </div>
                    {item.observacao && <div className="col-span-2"><dt className="text-xs text-muted-foreground">Observação</dt><dd className="mt-0.5 break-words">{item.observacao}</dd></div>}
                  </>
                )}
              </dl>
              {podeAlterar && (
                <div className="mt-4 flex flex-wrap gap-2">
                  {item.realizado ? (
                    <Button type="button" variant="destructive" className="min-h-11 flex-1" disabled={ocupado} onClick={() => aoRecusar?.(item)}>
                      <XCircle aria-hidden="true" /> Recusar
                    </Button>
                  ) : (
                    <Button type="button" variant="outline" className="min-h-11 flex-1" disabled={ocupado} onClick={() => aoReabrir?.(item)}>
                      <RotateCcw aria-hidden="true" /> Reabrir
                    </Button>
                  )}
                </div>
              )}
              <div className="mt-3"><HistoricoItem itemId={item.id} motivoNome={motivoNome} /></div>
            </li>
          );
        })}
      </ul>

      <div
        className="hidden overflow-x-auto rounded-xl border border-border bg-card shadow-sm sm:block"
        role="region"
        aria-label="Tabela de itens do lote"
        tabIndex={0}
      >
        <Table className="min-w-[940px]">
          <caption className="sr-only">Itens auditados no lote, com situação, horário, duração e ações disponíveis.</caption>
          <TableHeader>
            <TableRow className="bg-muted/40 hover:bg-muted/40">
              <TableHead scope="col">Matrícula</TableHead>
              <TableHead scope="col">Atividade</TableHead>
              <TableHead scope="col">Data</TableHead>
              <TableHead scope="col">Horário</TableHead>
              <TableHead scope="col">Duração</TableHead>
              <TableHead scope="col">Situação</TableHead>
              <TableHead scope="col">Motivos / observação</TableHead>
              {podeAlterar && <TableHead scope="col">Ação</TableHead>}
            </TableRow>
          </TableHeader>
          <TableBody>
            {itens.map((item) => {
              const ocupado = itemEmMutacao === item.id;
              return (
                <Fragment key={item.id}>
                  <TableRow>
                    <TableCell className="font-medium">{item.matricula}{item.celula && <span className="block text-xs font-normal text-muted-foreground">{item.celula}</span>}</TableCell>
                    <TableCell className="max-w-56 whitespace-normal">{atividadeNome(item.atividade_id)}</TableCell>
                    <TableCell>{item.data_atividade}</TableCell>
                    <TableCell>{horarioLabel(item)}</TableCell>
                    <TableCell>
                      <span className="inline-flex items-center gap-1.5">
                        {item.flag_menor_5min && <AlertTriangle aria-label="Abaixo de cinco minutos" className="size-3.5 text-amber-600" />}
                        {duracaoLabel(item)}
                      </span>
                    </TableCell>
                    <TableCell>{situacao(item.realizado)}<span className="sr-only">, versão {item.versao}</span></TableCell>
                    <TableCell className="max-w-64 whitespace-normal text-sm text-muted-foreground">
                      {item.motivo_ajuste && <span className="block break-words">{item.motivo_ajuste}</span>}
                      {!item.realizado && <><span className="block">Recusa · {motivoNome(item.motivo_recusa_id)}</span>{item.observacao && <span className="mt-1 block break-words">{item.observacao}</span>}</>}
                    </TableCell>
                    {podeAlterar && (
                      <TableCell>
                        {item.realizado ? (
                          <Button type="button" variant="destructive" size="sm" className="min-h-11" disabled={alteracaoPendente || ocupado} onClick={() => aoRecusar?.(item)}>
                            <XCircle aria-hidden="true" /> Recusar
                          </Button>
                        ) : (
                          <Button type="button" variant="outline" size="sm" className="min-h-11" disabled={alteracaoPendente || ocupado} onClick={() => aoReabrir?.(item)}>
                            <RotateCcw aria-hidden="true" /> Reabrir
                          </Button>
                        )}
                      </TableCell>
                    )}
                  </TableRow>
                  <TableRow>
                    <TableCell colSpan={podeAlterar ? 8 : 7} className="px-4 pt-0">
                      <HistoricoItem itemId={item.id} motivoNome={motivoNome} />
                    </TableCell>
                  </TableRow>
                </Fragment>
              );
            })}
          </TableBody>
        </Table>
      </div>
    </>
  );
}
