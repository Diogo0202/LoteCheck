import { CalendarDays, ListOrdered, Tag, UserRound } from "lucide-react";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import type { SolicitacoesResumo } from "./types";

const numeros = new Intl.NumberFormat("pt-BR");

function matriculas(total: number) {
  return `${numeros.format(total)} ${total === 1 ? "matrícula" : "matrículas"}`;
}

export function Solicitacoes({ dados }: { dados: SolicitacoesResumo }) {
  const dia = dados.dia_recorde;
  const motivoDia = dados.motivo_dia_recorde;
  const motivo = dados.motivo_lider;
  const autor = dados.autor_lider;
  const maximo = dados.supervisores[0]?.total_matriculas ?? 1;

  return (
    <section aria-label="Indicadores de chamados" className="space-y-5">
      <div className="grid gap-5 sm:grid-cols-2 2xl:grid-cols-[1.2fr_1fr_1fr]">
        <Card className="bg-[#153f36] text-[#f1faf4] ring-0 sm:col-span-2 2xl:col-span-1 [--card-spacing:--spacing(5)]">
          <CardContent>
            <div className="flex items-start justify-between gap-3">
              <div className="min-w-0">
                <h2 className="text-sm font-medium text-[#c2dfd3]">Dia mais solicitado</h2>
                <p className="mt-2 text-2xl font-semibold tracking-tight sm:text-3xl">
                  {dia ? <time dateTime={dia.data}>{dia.data.split("-").reverse().join("/")}</time> : "Sem chamados"}
                </p>
              </div>
              <CalendarDays aria-hidden="true" className="size-9 shrink-0 rounded-lg bg-white/10 p-2 text-[#c2dfd3]" />
            </div>
            <p className="mt-2 text-sm text-[#d8ebe3]">{dia ? matriculas(dia.total_matriculas) : "Nenhum registro no período"}</p>
            {dia && (
              <div className="mt-4 border-t border-white/15 pt-3">
                <p className="text-xs text-[#c2dfd3]">Motivo mais pedido no dia</p>
                <p className="mt-1 break-words font-medium">{motivoDia ? `${motivoDia.motivo} (${matriculas(motivoDia.total_matriculas)})` : "Nenhum motivo informado"}</p>
              </div>
            )}
          </CardContent>
        </Card>

        <Card className="[--card-spacing:--spacing(5)]">
          <CardContent>
            <div className="flex items-start justify-between gap-3">
              <h2 className="text-sm font-medium text-muted-foreground">Motivo mais pedido no período</h2>
              <Tag aria-hidden="true" className="size-9 shrink-0 rounded-lg bg-accent p-2 text-primary" />
            </div>
            <p className="mt-2 break-words text-xl font-semibold tracking-tight">{motivo?.motivo ?? "Sem motivo informado"}</p>
            {motivo && <p className="mt-2 text-sm text-muted-foreground">{matriculas(motivo.total_matriculas)}</p>}
          </CardContent>
        </Card>

        <Card className="[--card-spacing:--spacing(5)]">
          <CardContent>
            <div className="flex items-start justify-between gap-3">
              <h2 className="text-sm font-medium text-muted-foreground">Quem mais registrou chamados</h2>
              <UserRound aria-hidden="true" className="size-9 shrink-0 rounded-lg bg-accent p-2 text-primary" />
            </div>
            <p className="mt-2 break-words text-xl font-semibold tracking-tight">{autor?.nome ?? "Sem registros"}</p>
            {autor && <p className="mt-2 text-sm text-muted-foreground">{matriculas(autor.total_matriculas)}</p>}
          </CardContent>
        </Card>
      </div>

      <Card className="[--card-spacing:--spacing(5)]">
        <CardHeader className="border-b">
          <div className="flex flex-wrap items-start justify-between gap-4">
            <div className="flex items-start gap-3">
              <ListOrdered aria-hidden="true" className="size-9 shrink-0 rounded-lg bg-accent p-2 text-primary" />
              <div>
                <CardTitle><h2>Supervisores com mais solicitações</h2></CardTitle>
                <CardDescription>Até cinco supervisores, por quantidade de matrículas solicitadas.</CardDescription>
              </div>
            </div>
            <div>
              <p className="text-lg font-semibold tabular-nums tracking-tight">{numeros.format(dados.total_matriculas)}</p>
              <p className="text-xs text-muted-foreground">Matrículas no período</p>
            </div>
          </div>
        </CardHeader>
        <CardContent>
          {dados.supervisores.length === 0 ? (
            <p className="rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground">
              Nenhum supervisor com solicitações no período.
            </p>
          ) : (
            <ol className="space-y-4" aria-label="Ranking por matrículas solicitadas">
              {dados.supervisores.map((supervisor) => (
                <li key={supervisor.id} className="space-y-2">
                  <div className="flex items-baseline justify-between gap-3 text-sm">
                    <span className="min-w-0 break-words font-medium">{supervisor.nome}</span>
                    <span className="shrink-0 tabular-nums text-muted-foreground">{matriculas(supervisor.total_matriculas)}</span>
                  </div>
                  <div aria-hidden="true" className="h-2.5 overflow-hidden rounded-full bg-muted">
                    <div className="h-full rounded-full bg-chart-1" style={{ width: `${supervisor.total_matriculas / maximo * 100}%` }} />
                  </div>
                </li>
              ))}
            </ol>
          )}
        </CardContent>
      </Card>
    </section>
  );
}
