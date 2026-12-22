"use client";

import { useQuery } from "@tanstack/react-query";
import { ChevronDown, ChevronUp, History } from "lucide-react";
import { useState } from "react";
import { ApiError, apiJson } from "@/lib/api/client";
import { auditoriaKeys } from "./query-keys";
import type { ApiResponse, EntradaHistorico } from "./types";

function formatoDataHora(value: string): string {
  return new Intl.DateTimeFormat("pt-BR", {
    dateStyle: "short",
    timeStyle: "short",
  }).format(new Date(value));
}

export function HistoricoItem({
  itemId,
  motivoNome,
}: {
  itemId: number;
  motivoNome: (id: number | null) => string;
}) {
  const [aberto, setAberto] = useState(false);
  const historico = useQuery({
    queryKey: auditoriaKeys.historico(itemId),
    queryFn: ({ signal }) =>
      apiJson<ApiResponse<EntradaHistorico[]>>(`/api/itens/${itemId}/historico`, { signal }).then(
        (response) => response.data,
      ),
    enabled: aberto,
  });

  return (
    <div className="border-t border-border/70 pt-3">
      <button
        type="button"
        aria-expanded={aberto}
        className="inline-flex min-h-11 items-center gap-2 rounded-md px-2 text-sm font-medium text-primary underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
        onClick={() => setAberto((current) => !current)}
      >
        <History aria-hidden="true" className="size-4" />
        Histórico do item
        {aberto ? <ChevronUp aria-hidden="true" className="size-4" /> : <ChevronDown aria-hidden="true" className="size-4" />}
      </button>

      {aberto && (
        <div className="mt-3 space-y-3" aria-live="polite">
          {historico.isPending && <p className="text-sm text-muted-foreground">Carregando histórico…</p>}
          {historico.error && (
            <p className="text-sm text-destructive" role="alert">
              {historico.error instanceof ApiError && historico.error.status === 404
                ? "O item não foi encontrado."
                : "Não foi possível carregar o histórico."}
            </p>
          )}
          {historico.data?.length === 0 && <p className="text-sm text-muted-foreground">Nenhuma alteração registrada.</p>}
          {historico.data && historico.data.length > 0 && (
            <ol className="space-y-2 border-l border-border pl-4">
              {historico.data.map((entrada) => (
                <li key={`${itemId}-${entrada.versao}`} className="relative space-y-1 text-sm">
                  <span className="absolute -left-[1.35rem] top-1.5 size-2 rounded-full bg-primary" aria-hidden="true" />
                  <p className="font-medium">
                    {entrada.realizado_novo ? "Reaberto como realizado" : `Recusado, ${motivoNome(entrada.motivo_recusa_id)}`}
                    <span className="ml-2 font-normal text-muted-foreground">v{entrada.versao}</span>
                  </p>
                  <p className="text-muted-foreground">
                    {entrada.autor_nome ?? `Usuário ${entrada.autor_id}`} · {formatoDataHora(entrada.ocorrido_em)}
                  </p>
                  {entrada.observacao && <p className="break-words text-muted-foreground">{entrada.observacao}</p>}
                </li>
              ))}
            </ol>
          )}
        </div>
      )}
    </div>
  );
}
