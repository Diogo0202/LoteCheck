"use client";

import { useState } from "react";
import {
  Bar,
  BarChart,
  CartesianGrid,
  Line,
  LineChart,
  ResponsiveContainer,
  Tooltip,
  XAxis,
  YAxis,
} from "recharts";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Button } from "@/components/ui/button";
import type { DashboardData } from "./types";

function inteiro(value: number | string): number {
  const n = Number(value);
  return Number.isFinite(n) ? n : 0;
}

function formatarData(value: string): string {
  const data = new Date(`${value}T12:00:00`);
  return new Intl.DateTimeFormat("pt-BR", { day: "2-digit", month: "2-digit" }).format(data);
}

function vazio(dias: { total_itens: number | string }[]): boolean {
  return dias.every((dia) => inteiro(dia.total_itens) === 0);
}

export function DashboardCharts({ dados }: { dados: DashboardData }) {
  const [visao, setVisao] = useState<"semana" | "diario">("diario");
  const serie = visao === "semana" ? dados.por_dia_semana : dados.evolucao_diaria;

  return (
    <section className="grid gap-5 xl:grid-cols-[minmax(0,1.55fr)_minmax(18rem,0.85fr)]">
      <Card className="min-w-0">
        <CardHeader className="flex flex-row flex-wrap items-start justify-between gap-3 border-b border-border/70">
          <div>
            <CardTitle>Atividade ao longo do tempo</CardTitle>
            <CardDescription>Itens realizados e recusados no período selecionado.</CardDescription>
          </div>
          <div className="flex gap-1 rounded-lg bg-muted p-1" aria-label="Intervalo do gráfico">
            <Button type="button" size="sm" variant={visao === "semana" ? "secondary" : "ghost"}
              aria-pressed={visao === "semana"} onClick={() => setVisao("semana")}>
              Dia da semana
            </Button>
            <Button type="button" size="sm" variant={visao === "diario" ? "secondary" : "ghost"}
              aria-pressed={visao === "diario"} onClick={() => setVisao("diario")}>
              Diário
            </Button>
          </div>
        </CardHeader>
        <CardContent className="pt-5">
          {vazio(serie) ? (
            <div className="grid min-h-64 place-items-center rounded-xl border border-dashed border-border text-center text-sm text-muted-foreground">
              Nenhum item nessa janela.
            </div>
          ) : (
            <div className="h-72 w-full" role="img" aria-label={visao === "semana" ? "Itens por dia da semana" : "Evolução diária dos itens"}>
              <ResponsiveContainer width="100%" height="100%">
                {visao === "semana" ? (
                  <BarChart data={dados.por_dia_semana} margin={{ top: 12, right: 8, left: -18, bottom: 0 }}>
                    <CartesianGrid vertical={false} stroke="var(--border)" strokeDasharray="4 4" />
                    <XAxis dataKey="nome_dia" tickLine={false} axisLine={false} tick={{ fill: "var(--muted-foreground)", fontSize: 11 }} />
                    <YAxis allowDecimals={false} tickLine={false} axisLine={false} tick={{ fill: "var(--muted-foreground)", fontSize: 11 }} />
                    <Tooltip formatter={(value, name) => [Number(value).toLocaleString("pt-BR"), name === "realizados" ? "Realizados" : "Recusados"]}
                      contentStyle={{ borderRadius: 12, borderColor: "var(--border)", background: "var(--card)" }} />
                    <Bar dataKey="realizados" name="Realizados" fill="var(--chart-2)" radius={[5, 5, 0, 0]} />
                    <Bar dataKey="recusados" name="Recusados" fill="var(--destructive)" radius={[5, 5, 0, 0]} />
                  </BarChart>
                ) : (
                  <LineChart data={dados.evolucao_diaria} margin={{ top: 12, right: 12, left: -18, bottom: 0 }}>
                    <CartesianGrid vertical={false} stroke="var(--border)" strokeDasharray="4 4" />
                    <XAxis dataKey="data" tickLine={false} axisLine={false} minTickGap={28}
                      tickFormatter={formatarData} tick={{ fill: "var(--muted-foreground)", fontSize: 11 }} />
                    <YAxis allowDecimals={false} tickLine={false} axisLine={false} tick={{ fill: "var(--muted-foreground)", fontSize: 11 }} />
                    <Tooltip labelFormatter={(label) => formatarData(String(label))}
                      formatter={(value, name) => [Number(value).toLocaleString("pt-BR"), name === "realizados" ? "Realizados" : "Recusados"]}
                      contentStyle={{ borderRadius: 12, borderColor: "var(--border)", background: "var(--card)" }} />
                    <Line type="monotone" dataKey="realizados" name="Realizados" stroke="var(--chart-2)" strokeWidth={2.5} dot={false} activeDot={{ r: 4 }} isAnimationActive={false} />
                    <Line type="monotone" dataKey="recusados" name="Recusados" stroke="var(--destructive)" strokeWidth={2} dot={false} activeDot={{ r: 4 }} isAnimationActive={false} />
                  </LineChart>
                )}
              </ResponsiveContainer>
            </div>
          )}
          <div className="mt-3 flex flex-wrap gap-4 text-xs text-muted-foreground">
            <span className="inline-flex items-center gap-2"><i className="size-2.5 rounded-full bg-[var(--chart-2)]" />Realizados</span>
            <span className="inline-flex items-center gap-2"><i className="size-2.5 rounded-full bg-destructive" />Recusados</span>
          </div>
        </CardContent>
      </Card>

      <Card className="min-w-0">
        <CardHeader className="border-b border-border/70">
          <CardTitle>Atividades realizadas</CardTitle>
          <CardDescription>As cinco atividades com maior volume.</CardDescription>
        </CardHeader>
        <CardContent className="space-y-5 pt-5">
          {dados.top_atividades_realizadas.length === 0 ? (
            <p className="rounded-xl border border-dashed border-border p-6 text-center text-sm text-muted-foreground">
              Ainda não há atividades realizadas nessa janela.
            </p>
          ) : dados.top_atividades_realizadas.map((atividade, index) => {
            const maximo = Math.max(...dados.top_atividades_realizadas.map((item) => inteiro(item.total_itens)), 1);
            const total = inteiro(atividade.total_itens);
            return (
              <div key={atividade.atividade_id} className="space-y-2">
                <div className="flex items-baseline justify-between gap-3 text-sm">
                  <span className="min-w-0 truncate font-medium">{index + 1}. {atividade.nome}</span>
                  <span className="shrink-0 font-semibold tabular-nums">{total.toLocaleString("pt-BR")}</span>
                </div>
                <div className="h-2 overflow-hidden rounded-full bg-muted" aria-label={`${atividade.nome}: ${total} itens`}>
                  <div className="h-full rounded-full bg-primary" style={{ width: `${(total / maximo) * 100}%` }} />
                </div>
                {inteiro(atividade.menores_5_minutos) > 0 && (
                  <p className="text-xs text-muted-foreground">{inteiro(atividade.menores_5_minutos).toLocaleString("pt-BR")} com menos de 5 min</p>
                )}
              </div>
            );
          })}
        </CardContent>
      </Card>
    </section>
  );
}
