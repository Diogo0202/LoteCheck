"use client";

import { useState } from "react";
import { useQuery } from "@tanstack/react-query";
import { ArrowUpRight, Download, FileSpreadsheet, Search, UserRound } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from "@/components/ui/sheet";
import { ApiError, apiJson } from "@/lib/api/client";
import type { HistoricoSupervisorData, LoteDetalhe, SupervisorResumo } from "./types";

const numero = (value: number | string) => {
  const parsed = Number(value);
  return Number.isFinite(parsed) ? parsed : 0;
};

const quantidade = (value: number | string) => numero(value).toLocaleString("pt-BR");
const percentual = (value: number | string) => `${numero(value).toLocaleString("pt-BR", { maximumFractionDigits: 2 })}%`;

function dataBr(value: string): string {
  const data = new Date(`${value.slice(0, 10)}T12:00:00`);
  return new Intl.DateTimeFormat("pt-BR").format(data);
}

function mensagemErro(error: unknown): string {
  if (error instanceof ApiError && error.status === 404) return "Lote não encontrado. Confira o código e tente de novo.";
  return "Não foi possível carregar os dados. Tente novamente.";
}

function nomeAtividade(item: LoteDetalhe["data"]["itens"][number]): string {
  if (typeof item.atividade === "string") return item.atividade;
  return item.atividade?.nome ?? item.atividade_nome ?? (item.atividade_id === null ? "Não informada" : `Atividade ${item.atividade_id}`);
}

function nomeMotivo(item: LoteDetalhe["data"]["itens"][number]): string {
  if (typeof item.motivo_recusa === "string") return item.motivo_recusa;
  return item.motivo_recusa?.descricao ?? (item.motivo_recusa_id ? `Motivo ${item.motivo_recusa_id}` : "Sem motivo");
}

export function SupervisorDrawer({
  aberto,
  supervisor,
  dias,
  aoFechar,
}: {
  aberto: boolean;
  supervisor: SupervisorResumo | null;
  dias: number;
  aoFechar: () => void;
}) {
  const [codigoBusca, setCodigoBusca] = useState("");
  const [codigoSelecionado, setCodigoSelecionado] = useState<string | null>(null);
  const supervisorId = supervisor?.supervisor_id ?? 0;
  const historico = useQuery({
    queryKey: ["historico-supervisor", supervisorId, dias],
    queryFn: ({ signal }) => apiJson<HistoricoSupervisorData>(
      `/api/supervisores/${supervisorId}/historico?dias=${dias}`,
      { signal },
    ),
    enabled: aberto && supervisorId > 0,
  });
  const codigo = codigoSelecionado ?? historico.data?.lotes[0]?.codigo ?? "";
  const lote = useQuery({
    queryKey: ["detalhe-lote", codigo],
    queryFn: ({ signal }) => apiJson<LoteDetalhe>(`/api/lote?codigo=${encodeURIComponent(codigo)}`, { signal }),
    enabled: aberto && codigo.length > 0,
  });

  function buscarLote(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const codigoLimpo = codigoBusca.trim();
    if (!codigoLimpo) return;
    setCodigoSelecionado(codigoLimpo);
  }

  function escolherLote(value: string) {
    setCodigoSelecionado(value);
    setCodigoBusca(value);
  }

  return (
    <Sheet open={aberto} onOpenChange={(open) => {
      if (!open) {
        setCodigoBusca("");
        setCodigoSelecionado(null);
        aoFechar();
      }
    }}>
      <SheetContent side="right" className="w-full gap-0 overflow-y-auto p-0 sm:max-w-2xl">
        <SheetHeader className="border-b border-border px-5 py-5 pr-14 sm:px-7">
          <p className="flex items-center gap-2 text-xs font-semibold uppercase tracking-[0.12em] text-primary">
            <UserRound aria-hidden="true" className="size-4" /> Desempenho do supervisor
          </p>
          <SheetTitle className="text-xl">{supervisor?.nome ?? "Supervisor"}</SheetTitle>
          <SheetDescription>
            Últimos {dias} dias, de {historico.data ? dataBr(historico.data.janela.inicio) : "…"} a {historico.data ? dataBr(historico.data.janela.fim) : "…"}.
          </SheetDescription>
        </SheetHeader>

        <div className="space-y-6 px-5 py-5 sm:px-7">
          {historico.isPending && <p role="status" className="rounded-xl bg-muted p-5 text-sm text-muted-foreground">Carregando histórico…</p>}
          {historico.isError && (
            <div role="alert" className="space-y-3 rounded-xl border border-destructive/40 bg-destructive/5 p-4 text-sm">
              <p>{mensagemErro(historico.error)}</p>
              <Button variant="outline" onClick={() => void historico.refetch()}>Tentar novamente</Button>
            </div>
          )}

          {historico.data && (
            <>
              <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                <Resumo label="Itens" valor={quantidade(historico.data.totais.total_itens)} />
                <Resumo label="Realizados" valor={quantidade(historico.data.totais.realizados)} />
                <Resumo label="Recusados" valor={quantidade(historico.data.totais.recusados)} />
                <Resumo label="Taxa" valor={percentual(historico.data.totais.taxa_realizacao)} />
              </div>

              <section className="space-y-3">
                <div>
                  <h3 className="text-sm font-semibold">Lotes do período</h3>
                  <p className="text-sm text-muted-foreground">Escolha um lote para consultar os itens originais.</p>
                </div>
                {historico.data.lotes.length > 0 ? (
                  <select aria-label="Selecionar lote" value={codigo} onChange={(event) => escolherLote(event.target.value)}
                    className="min-h-11 w-full rounded-lg border border-input bg-background px-3 text-sm outline-none focus-visible:ring-3 focus-visible:ring-ring/50">
                    {historico.data.lotes.map((item) => (
                      <option key={item.codigo} value={item.codigo}>{item.codigo} · {dataBr(item.data_fim)} · {quantidade(item.total_itens)} itens</option>
                    ))}
                  </select>
                ) : (
                  <p className="rounded-xl border border-dashed border-border p-4 text-sm text-muted-foreground">Nenhum lote nesse período.</p>
                )}
                <form onSubmit={buscarLote} className="flex gap-2">
                  <label htmlFor="buscar-codigo-lote" className="sr-only">Localizar lote por código</label>
                  <Input id="buscar-codigo-lote" value={codigoBusca} onChange={(event) => setCodigoBusca(event.target.value)}
                    placeholder="Código do lote" autoComplete="off" className="min-h-11" />
                  <Button type="submit" variant="outline" className="min-h-11 px-3" aria-label="Buscar lote">
                    <Search aria-hidden="true" /> <span className="hidden sm:inline">Buscar</span>
                  </Button>
                </form>
              </section>

              {codigo && (
                <section className="space-y-3 border-t border-border pt-5">
                  <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                      <h3 className="flex items-center gap-2 text-sm font-semibold"><FileSpreadsheet aria-hidden="true" className="size-4 text-primary" /> Planilha do lote</h3>
                      <p className="mt-1 break-all text-sm text-muted-foreground">{codigo}</p>
                    </div>
                    {lote.data && <div className="flex flex-wrap gap-2">
                      <a className="inline-flex min-h-9 items-center gap-2 rounded-lg border border-border px-3 text-sm font-medium hover:bg-muted"
                        href={`/api/lote/export.xlsx?codigo=${encodeURIComponent(lote.data.data.codigo_id_chamado)}`}>
                        <Download aria-hidden="true" className="size-4" /> Exportar
                      </a>
                      <a className="inline-flex min-h-9 items-center gap-2 rounded-lg bg-primary px-3 text-sm font-medium text-primary-foreground hover:bg-primary/85"
                        href={`/auditoria/${encodeURIComponent(codigo)}`}>
                        Abrir auditoria <ArrowUpRight aria-hidden="true" className="size-4" />
                      </a>
                    </div>}
                  </div>

                  {lote.isPending && <p role="status" className="rounded-xl bg-muted p-4 text-sm text-muted-foreground">Carregando itens da planilha…</p>}
                  {lote.isError && (
                    <div role="alert" className="space-y-3 rounded-xl border border-destructive/40 bg-destructive/5 p-4 text-sm">
                      <p>{mensagemErro(lote.error)}</p>
                      <Button variant="outline" onClick={() => void lote.refetch()}>Tentar novamente</Button>
                    </div>
                  )}
                  {lote.data && <ItensDoLote lote={lote.data.data} />}
                </section>
              )}
            </>
          )}
        </div>
      </SheetContent>
    </Sheet>
  );
}

function Resumo({ label, valor }: { label: string; valor: string }) {
  return <div className="rounded-xl bg-muted/70 p-3">
    <p className="text-xs text-muted-foreground">{label}</p>
    <p className="mt-1 text-lg font-semibold tabular-nums">{valor}</p>
  </div>;
}

function ItensDoLote({ lote }: { lote: LoteDetalhe["data"] }) {
  if (lote.itens.length === 0) return <p className="rounded-xl border border-dashed border-border p-5 text-center text-sm text-muted-foreground">Esse lote não tem itens disponíveis.</p>;

  return <div className="max-h-[45vh] overflow-auto rounded-xl border border-border">
    <table className="w-full min-w-[1120px] text-left text-sm">
      <thead className="sticky top-0 bg-muted text-xs text-muted-foreground">
        <tr>
          <th className="p-3">Linha</th><th className="p-3">Matrícula</th><th className="p-3">Célula</th><th className="p-3">Data</th>
          <th className="p-3">Horário</th><th className="p-3">Atividade</th><th className="p-3">Ajuste</th><th className="p-3">Resultado</th><th className="p-3">Motivo da recusa</th><th className="p-3">Observação</th><th className="p-3">Duração</th>
        </tr>
      </thead>
      <tbody>
        {lote.itens.map((item) => (
          <tr key={item.id} className="border-t border-border align-top">
            <td className="p-3 tabular-nums">{item.linha_planilha ?? "n/d"}</td>
            <td className="p-3 font-medium">{item.matricula}</td>
            <td className="p-3">{item.celula ?? "Não informada"}</td>
            <td className="p-3">{dataBr(item.data_atividade)}</td>
            <td className="p-3 tabular-nums">{item.hora_inicio && item.hora_fim ? `${item.hora_inicio.slice(0, 5)} a ${item.hora_fim.slice(0, 5)}` : "Não informado"}</td>
            <td className="max-w-48 whitespace-normal p-3">{nomeAtividade(item)}</td>
            <td className="max-w-48 whitespace-normal p-3">{item.motivo_ajuste ?? "Não informado"}</td>
            <td className="p-3"><span className={item.realizado ? "text-emerald-700 dark:text-emerald-300" : "text-destructive"}>{item.realizado ? "Realizado" : "Recusado"}</span></td>
            <td className="max-w-48 whitespace-normal p-3 text-muted-foreground">{item.realizado ? "Não se aplica" : nomeMotivo(item)}</td>
            <td className="max-w-48 whitespace-normal p-3 text-muted-foreground">{item.observacao ?? "Sem observação"}</td>
            <td className="p-3 tabular-nums">{typeof item.duracao_min === "number" ? `${item.duracao_min} min` : "Não informada"}</td>
          </tr>
        ))}
      </tbody>
    </table>
  </div>;
}
