"use client";

import { useState } from "react";
import { useQuery } from "@tanstack/react-query";
import { Activity, CalendarDays, CheckCircle2, ShieldAlert, UsersRound } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select";
import { ApiError, apiJson } from "@/lib/api/client";
import { DashboardCharts } from "@/features/dashboard/dashboard-charts";
import { Solicitacoes } from "@/features/dashboard/solicitacoes";
import { SupervisorDrawer } from "@/features/dashboard/supervisor-drawer";
import type { DashboardData, SupervisorResumo } from "@/features/dashboard/types";

const janelas = [30, 90, 180, 365];

function n(value: number | string): number {
  const parsed = Number(value);
  return Number.isFinite(parsed) ? parsed : 0;
}

function numero(value: number | string): string {
  return n(value).toLocaleString("pt-BR");
}

function percentual(value: number | string): string {
  return `${n(value).toLocaleString("pt-BR", { maximumFractionDigits: 2 })}%`;
}

function dataBr(value: string): string {
  return new Intl.DateTimeFormat("pt-BR").format(new Date(`${value.slice(0, 10)}T12:00:00`));
}

function erroApi(error: unknown): string {
  if (error instanceof ApiError && error.status === 401) return "Sua sessão expirou. Entre novamente para ver os dados.";
  return "O painel não respondeu. Tente carregar os dados novamente.";
}

export default function PainelPage() {
  const [dias, setDias] = useState(90);
  const [supervisorAberto, setSupervisorAberto] = useState<SupervisorResumo | null>(null);
  const consulta = useQuery({
    queryKey: ["dashboard", dias],
    queryFn: ({ signal }) => apiJson<DashboardData>(`/api/dashboard?dias=${dias}`, { signal }),
    staleTime: 30_000,
  });

  return (
    <div className="space-y-8">
      <section className="flex flex-col justify-between gap-5 md:flex-row md:items-end">
        <div className="max-w-2xl space-y-2">
          <h1 className="text-3xl font-semibold tracking-tight sm:text-4xl">Dashboard de chamados</h1>
          <p className="text-muted-foreground">Cada matrícula conta uma vez por chamado, na data do registro.</p>
        </div>
        <div className="flex flex-wrap items-end gap-3">
          <div className="space-y-1.5">
            <label htmlFor="janela-dashboard" className="text-xs font-medium text-muted-foreground">Janela de análise</label>
            <Select value={String(dias)} onValueChange={(value) => { if (value) setDias(Number(value)); }}>
              <SelectTrigger id="janela-dashboard" className="min-h-10 w-40" aria-label="Janela de análise">
                <SelectValue>{dias} dias</SelectValue>
              </SelectTrigger>
              <SelectContent>
                {janelas.map((janela) => <SelectItem key={janela} value={String(janela)}>{janela} dias</SelectItem>)}
              </SelectContent>
            </Select>
          </div>
        </div>
      </section>

      {consulta.isPending && (
        <section className="space-y-5" aria-label="Carregando painel" role="status">
          <p className="text-sm text-muted-foreground">Buscando dados do painel…</p>
          <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">{[1, 2, 3, 4].map((item) => <div key={item} className="h-32 animate-pulse rounded-2xl bg-muted" />)}</div>
          <div className="h-80 animate-pulse rounded-2xl bg-muted" />
        </section>
      )}

      {consulta.isError && (
        <Card role="alert" className="border-destructive/40">
          <CardContent className="flex flex-col items-start gap-4 py-6 sm:flex-row sm:items-center sm:justify-between">
            <div className="flex items-start gap-3">
              <ShieldAlert aria-hidden="true" className="mt-0.5 size-5 shrink-0 text-destructive" />
              <p className="text-sm">{erroApi(consulta.error)}</p>
            </div>
            <Button variant="outline" onClick={() => void consulta.refetch()}>Tentar novamente</Button>
          </CardContent>
        </Card>
      )}

      {consulta.data && (
        <>
          <div className="flex flex-wrap items-center justify-between gap-2 text-sm text-muted-foreground">
            <span className="inline-flex items-center gap-2"><CalendarDays aria-hidden="true" className="size-4" />
              {dataBr(consulta.data.janela.inicio)} a {dataBr(consulta.data.janela.fim)}</span>
          </div>

          <Solicitacoes dados={consulta.data.solicitacoes} />

          <div className="space-y-1 border-t border-border pt-6">
            <h2 className="text-xl font-semibold tracking-tight">Resultados de auditoria</h2>
            <p className="text-sm text-muted-foreground">Acompanhe os itens realizados e recusados pela data da atividade.</p>
          </div>

          <section aria-label="Indicadores do período" className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <Indicador titulo="Taxa de realização" valor={percentual(consulta.data.kpis.taxa_realizacao)}
              detalhe={`${numero(consulta.data.kpis.realizados)} realizados de ${numero(consulta.data.kpis.total_itens)}`}
              icone={<CheckCircle2 aria-hidden="true" />} destaque />
            <Indicador titulo="Itens auditados" valor={numero(consulta.data.kpis.total_itens)}
              detalhe={`${numero(consulta.data.kpis.recusados)} recusados`} icone={<Activity aria-hidden="true" />} />
            <Indicador titulo="Dia com maior volume"
              valor={consulta.data.kpis.dia_recorde ? dataBr(consulta.data.kpis.dia_recorde.data) : "Sem dados"}
              detalhe={consulta.data.kpis.dia_recorde ? `${numero(consulta.data.kpis.dia_recorde.total_itens)} itens` : "Nenhum item no período"}
              icone={<CalendarDays aria-hidden="true" />} />
            <Indicador titulo="Motivo de recusa mais frequente"
              valor={consulta.data.kpis.ajuste_top?.descricao ?? "Sem dados"}
              detalhe={consulta.data.kpis.ajuste_top ? `${numero(consulta.data.kpis.ajuste_top.total_itens)} recusas` : "Nenhuma recusa no período"}
              icone={<ShieldAlert aria-hidden="true" />} />
          </section>

          <DashboardCharts dados={consulta.data} />

          <Card>
            <CardHeader className="flex flex-row flex-wrap items-start justify-between gap-3 border-b border-border/70">
              <div>
                <CardTitle>Supervisores</CardTitle>
                <CardDescription>Ordenados pela taxa de realização. Selecione um nome para ver os lotes.</CardDescription>
              </div>
              {consulta.data.kpis.supervisor_lider && (
                <div className="inline-flex items-center gap-2 rounded-lg bg-primary/10 px-3 py-2 text-sm text-primary">
                  <UsersRound aria-hidden="true" className="size-4" /> Referência: {consulta.data.kpis.supervisor_lider.nome}
                </div>
              )}
            </CardHeader>
            <CardContent className="p-0">
              {consulta.data.ranking_supervisores.length === 0 ? (
                <p className="p-7 text-center text-sm text-muted-foreground">Ainda não há dados de supervisores nessa janela.</p>
              ) : (
                <div className="overflow-x-auto">
                  <table className="w-full min-w-[640px] text-left text-sm">
                    <thead className="bg-muted/50 text-xs uppercase tracking-wide text-muted-foreground">
                      <tr><th className="px-5 py-3">#</th><th className="px-3 py-3">Supervisor</th><th className="px-3 py-3">Itens</th><th className="px-3 py-3">Realizados</th><th className="px-3 py-3">Recusados</th><th className="px-5 py-3 text-right">Taxa</th></tr>
                    </thead>
                    <tbody>
                      {consulta.data.ranking_supervisores.map((item, index) => (
                        <tr key={item.supervisor_id} className="border-t border-border hover:bg-muted/40">
                          <td className="px-5 py-3 text-muted-foreground">{item.posicao ?? index + 1}</td>
                          <td className="px-3 py-3">
                            <button type="button" className="font-medium text-primary underline-offset-4 hover:underline focus-visible:rounded focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                              onClick={() => setSupervisorAberto(item)} aria-label={`Abrir lotes de ${item.nome}`}>
                              {item.nome}
                            </button>
                          </td>
                          <td className="px-3 py-3 tabular-nums">{numero(item.total_itens)}</td>
                          <td className="px-3 py-3 tabular-nums">{numero(item.realizados)}</td>
                          <td className="px-3 py-3 tabular-nums">{numero(item.recusados)}</td>
                          <td className="px-5 py-3 text-right font-semibold tabular-nums">{percentual(item.taxa_realizacao)}</td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              )}
            </CardContent>
          </Card>
        </>
      )}

      <SupervisorDrawer aberto={supervisorAberto !== null} supervisor={supervisorAberto} dias={dias}
        aoFechar={() => setSupervisorAberto(null)} />
    </div>
  );
}

function Indicador({
  titulo,
  valor,
  detalhe,
  icone,
  destaque = false,
}: {
  titulo: string;
  valor: string;
  detalhe: string;
  icone: React.ReactNode;
  destaque?: boolean;
}) {
  return (
    <Card className={destaque ? "border-primary/20 bg-primary/[0.035]" : undefined}>
      <CardContent className="flex min-h-32 items-start justify-between gap-3 py-5">
        <div className="min-w-0">
          <p className="text-sm text-muted-foreground">{titulo}</p>
          <p className="mt-2 break-words text-2xl font-semibold tracking-tight">{valor}</p>
          <p className="mt-1 text-xs text-muted-foreground">{detalhe}</p>
        </div>
        <span className="grid size-10 shrink-0 place-items-center rounded-xl bg-muted text-primary [&_svg]:size-5">{icone}</span>
      </CardContent>
    </Card>
  );
}
