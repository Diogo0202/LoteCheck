"use client";

import { keepPreviousData, useQuery } from "@tanstack/react-query";
import { ArrowUpRight, ChevronLeft, ChevronRight } from "lucide-react";
import Link from "next/link";
import type { ReactNode } from "react";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { apiJson } from "@/lib/api/client";

type Chamado = {
  id: number;
  codigo_id_chamado: string;
  data_registro: string;
  nome_planilha: string | null;
  supervisor: string;
  autor: string;
  total_matriculas: number;
};

type PaginaChamados = {
  data: Chamado[];
  meta: { pagina: number; ultima_pagina: number; total: number };
};

const dataRegistro = new Intl.DateTimeFormat("pt-BR", {
  dateStyle: "short", timeStyle: "short", timeZone: "America/Sao_Paulo",
});

export function ListaChamados({ pagina, aoMudarPagina, children }: { pagina: number; aoMudarPagina: (pagina: number) => void; children: ReactNode }) {
  const consulta = useQuery({
    queryKey: ["chamados", pagina],
    queryFn: ({ signal }) => apiJson<PaginaChamados>(`/api/lotes?page=${pagina}`, { signal }),
    placeholderData: keepPreviousData,
  });
  const meta = consulta.data?.meta;

  return (
    <Card aria-busy={consulta.isFetching} className="min-w-0 [--card-spacing:--spacing(5)]">
      <CardHeader className="gap-4 border-b">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <CardTitle><h2>Chamados registrados</h2></CardTitle>
          {meta && <span className="text-sm text-muted-foreground">{meta.total.toLocaleString("pt-BR")} {meta.total === 1 ? "registro" : "registros"}</span>}
        </div>
        {children}
      </CardHeader>
      <CardContent className="space-y-4">
        {consulta.isPending && <p role="status" className="py-4 text-sm text-muted-foreground">Carregando chamados…</p>}
        {consulta.isError && (
          <div role="alert" className="flex flex-wrap items-center gap-3 py-2">
            <p className="text-sm">Não foi possível carregar os chamados.</p>
            <Button variant="outline" onClick={() => void consulta.refetch()}>Tentar novamente</Button>
          </div>
        )}
        {consulta.data?.data.length === 0 && (
          <p className="rounded-lg border border-dashed p-5 text-center text-muted-foreground">Nenhum chamado registrado.</p>
        )}
        {consulta.data && consulta.data.data.length > 0 && (
          <>
            <ul aria-label="Chamados registrados" className="space-y-3 md:hidden">
              {consulta.data.data.map((chamado) => (
                <li key={chamado.id} className="space-y-3 rounded-lg border p-4">
                  <div className="flex flex-wrap items-center justify-between gap-2">
                    <AbrirChamado codigo={chamado.codigo_id_chamado} />
                    <DataChamado data={chamado.data_registro} />
                  </div>
                  <dl className="grid grid-cols-2 gap-x-3 gap-y-2 text-sm">
                    <div className="min-w-0"><dt className="text-muted-foreground">Supervisor</dt><dd className="break-words">{chamado.supervisor}</dd></div>
                    <div className="min-w-0"><dt className="text-muted-foreground">Enviado por</dt><dd className="break-words">{chamado.autor}</dd></div>
                    <div className="min-w-0"><dt className="text-muted-foreground">Planilha</dt><dd className="break-words">{chamado.nome_planilha ?? "Sem nome registrado"}</dd></div>
                    <div><dt className="text-muted-foreground">Matrículas</dt><dd className="tabular-nums">{chamado.total_matriculas.toLocaleString("pt-BR")}</dd></div>
                  </dl>
                </li>
              ))}
            </ul>

            <div className="hidden md:block">
              <Table aria-label="Chamados registrados" className="min-w-[40rem]">
                <TableHeader>
                  <TableRow className="bg-muted/40">
                    <TableHead scope="col">Chamado</TableHead>
                    <TableHead scope="col">Registrado em</TableHead>
                    <TableHead scope="col">Supervisor</TableHead>
                    <TableHead scope="col">Enviado por</TableHead>
                    <TableHead scope="col">Planilha</TableHead>
                    <TableHead scope="col" className="text-right">Matrículas</TableHead>
                  </TableRow>
                </TableHeader>
                <TableBody>
                  {consulta.data.data.map((chamado) => (
                    <TableRow key={chamado.id}>
                      <TableCell><AbrirChamado codigo={chamado.codigo_id_chamado} /></TableCell>
                      <TableCell><DataChamado data={chamado.data_registro} /></TableCell>
                      <TableCell className="max-w-40 whitespace-normal break-words">{chamado.supervisor}</TableCell>
                      <TableCell className="max-w-40 whitespace-normal break-words">{chamado.autor}</TableCell>
                      <TableCell className="max-w-48 whitespace-normal break-words">{chamado.nome_planilha ?? "Sem nome registrado"}</TableCell>
                      <TableCell className="text-right tabular-nums">{chamado.total_matriculas.toLocaleString("pt-BR")}</TableCell>
                    </TableRow>
                  ))}
                </TableBody>
              </Table>
            </div>
          </>
        )}
        {meta && meta.ultima_pagina > 1 && (
          <nav aria-label="Páginas dos chamados" className="flex flex-wrap items-center justify-between gap-3 border-t pt-4">
            <p role="status" className="text-sm text-muted-foreground">Página {meta.pagina} de {meta.ultima_pagina}</p>
            <div className="flex gap-2">
              <Button variant="outline" className="min-h-11" disabled={pagina <= 1 || consulta.isPlaceholderData}
                onClick={() => aoMudarPagina(pagina - 1)}><ChevronLeft aria-hidden="true" /> Anterior</Button>
              <Button variant="outline" className="min-h-11" disabled={pagina >= meta.ultima_pagina || consulta.isPlaceholderData}
                onClick={() => aoMudarPagina(pagina + 1)}>Próxima <ChevronRight aria-hidden="true" /></Button>
            </div>
          </nav>
        )}
      </CardContent>
    </Card>
  );
}

function AbrirChamado({ codigo }: { codigo: string }) {
  return (
    <Link href={`/auditoria/${encodeURIComponent(codigo)}`} title={`Abrir auditoria de ${codigo}`}
      className="inline-flex min-h-10 max-w-full items-center gap-1.5 rounded-sm font-semibold text-primary underline-offset-4 hover:underline focus-visible:ring-2 focus-visible:ring-ring">
      <span className="whitespace-normal break-all">{codigo}</span><ArrowUpRight aria-hidden="true" className="size-3.5 shrink-0" />
    </Link>
  );
}

function DataChamado({ data }: { data: string }) {
  return <time dateTime={data} className="text-sm text-muted-foreground">{dataRegistro.format(new Date(data))}</time>;
}
