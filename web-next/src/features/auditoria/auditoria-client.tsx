"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { ArrowLeft, Download, FileSpreadsheet, LoaderCircle, XCircle } from "lucide-react";
import Link from "next/link";
import { useState, type FormEvent } from "react";
import { toast } from "sonner";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent } from "@/components/ui/card";
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { Textarea } from "@/components/ui/textarea";
import { ApiError, apiJson } from "@/lib/api/client";
import { useSessao } from "@/lib/api/sessao";
import { ItensTable } from "./itens-table";
import { auditoriaKeys } from "./query-keys";
import type { AlterarStatusPayload, ApiResponse, CatalogosAuditoria, ItemChamado, LoteAuditoria } from "./types";

function dataPtBr(value: string): string {
  return new Intl.DateTimeFormat("pt-BR", { dateStyle: "long" }).format(new Date(`${value.slice(0, 10)}T12:00:00`));
}

function mensagemErro(error: unknown): string {
  if (!(error instanceof ApiError)) return "Não foi possível salvar a alteração. Tente novamente.";
  if (error.status === 422) {
    const details = error.details as { errors?: Record<string, string[]>; message?: string } | null;
    return details?.errors?.motivo_recusa_id?.[0] ?? details?.message ?? "Confira o motivo informado e tente novamente.";
  }
  if (error.status === 403) return "Seu perfil não permite alterar este item.";
  if (error.status === 404) return "Este item não está mais disponível.";
  return error.message;
}

export function AuditoriaClient({ codigo }: { codigo: string }) {
  const queryClient = useQueryClient();
  const sessao = useSessao();
  const podeAlterar = sessao.data?.papel === "analista";
  const [itemParaRecusar, setItemParaRecusar] = useState<ItemChamado | null>(null);
  const [motivoId, setMotivoId] = useState("");
  const [observacao, setObservacao] = useState("");
  const loteKey = auditoriaKeys.lote(codigo);

  function fecharRecusa() {
    setItemParaRecusar(null);
    setMotivoId("");
    setObservacao("");
  }

  const loteQuery = useQuery({
    queryKey: loteKey,
    queryFn: ({ signal }) =>
      apiJson<ApiResponse<LoteAuditoria>>(`/api/lote?codigo=${encodeURIComponent(codigo)}`, { signal }).then(
        (response) => response.data,
      ),
  });
  const catalogosQuery = useQuery({
    queryKey: auditoriaKeys.catalogos,
    queryFn: ({ signal }) => apiJson<CatalogosAuditoria>("/api/catalogos", { signal }),
    staleTime: 5 * 60_000,
  });

  const statusMutation = useMutation({
    mutationFn: ({ itemId, payload }: { itemId: number; payload: AlterarStatusPayload }) =>
      apiJson<ApiResponse<ItemChamado>>(`/api/itens/${itemId}/status`, {
        method: "PATCH",
        body: JSON.stringify(payload),
      }).then((response) => response.data),
    onMutate: async ({ itemId, payload }) => {
      await queryClient.cancelQueries({ queryKey: loteKey });
      const anterior = queryClient.getQueryData<LoteAuditoria>(loteKey);
      if (anterior) {
        queryClient.setQueryData<LoteAuditoria>(loteKey, {
          ...anterior,
          itens: anterior.itens.map((item) => item.id === itemId ? {
            ...item,
            realizado: payload.realizado,
            motivo_recusa_id: payload.motivo_recusa_id ?? null,
            observacao: payload.observacao ?? null,
            versao: item.versao + 1,
          } : item),
        });
      }
      return { anterior };
    },
    onError: async (error, variables, context) => {
      if (context?.anterior) queryClient.setQueryData(loteKey, context.anterior);
      if (error instanceof ApiError && error.status === 409) {
        await Promise.all([
          queryClient.invalidateQueries({ queryKey: loteKey }),
          queryClient.invalidateQueries({ queryKey: auditoriaKeys.historico(variables.itemId) }),
        ]);
        fecharRecusa();
        toast.warning("Este item mudou em outra sessão. Recarregamos a versão atual.");
        return;
      }
      toast.error(mensagemErro(error));
    },
    onSuccess: async (item, variables) => {
      queryClient.setQueryData<LoteAuditoria>(loteKey, (anterior) => anterior && ({
        ...anterior,
        itens: anterior.itens.map((atual) => atual.id === item.id ? item : atual),
      }));
      await queryClient.invalidateQueries({ queryKey: auditoriaKeys.historico(variables.itemId) });
      toast.success(item.realizado ? "Item reaberto como realizado." : "Item recusado e salvo.");
      toast.info("O painel atualiza quando a projeção terminar.");
      window.setTimeout(() => {
        void queryClient.invalidateQueries({ queryKey: ["dashboard"] });
      }, 1_200);
    },
    onSettled: (_data, _error, variables) => {
      void queryClient.invalidateQueries({ queryKey: loteKey });
      void queryClient.invalidateQueries({ queryKey: auditoriaKeys.historico(variables.itemId) });
    },
  });

  function recusarItem(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!itemParaRecusar || !motivoId) return;
    statusMutation.mutate({
      itemId: itemParaRecusar.id,
      payload: {
        realizado: false,
        motivo_recusa_id: Number(motivoId),
        observacao: observacao.trim() || undefined,
        versao: itemParaRecusar.versao,
      },
    }, {
      onSuccess: fecharRecusa,
    });
  }

  function reabrirItem(item: ItemChamado) {
    statusMutation.mutate({ itemId: item.id, payload: { realizado: true, versao: item.versao } });
  }

  const motivos = catalogosQuery.data?.motivos_recusa ?? [];
  const atividades = catalogosQuery.data?.atividades ?? [];
  const motivoNome = (id: number | null) => motivos.find((motivo) => motivo.id === id)?.descricao ?? "Motivo removido";
  const atividadeNome = (id: number | null) => id === null ? "Não informada" : atividades.find((atividade) => atividade.id === id)?.nome ?? `Atividade ${id}`;

  if (loteQuery.isPending) {
    return <p className="flex min-h-64 items-center justify-center gap-2 text-muted-foreground" role="status"><LoaderCircle className="size-4 animate-spin" aria-hidden="true" />Carregando lote…</p>;
  }
  if (loteQuery.error) {
    const naoEncontrado = loteQuery.error instanceof ApiError && loteQuery.error.status === 404;
    return (
      <section className="mx-auto max-w-xl rounded-2xl border border-border bg-card p-6 text-center shadow-sm" aria-labelledby="erro-lote">
        <h1 id="erro-lote" className="text-xl font-semibold">{naoEncontrado ? "Lote não encontrado" : "Não foi possível abrir o lote"}</h1>
        <p className="mt-2 text-muted-foreground">{naoEncontrado ? `Confira o código ${codigo}.` : "Verifique a conexão e tente carregar novamente."}</p>
        {!naoEncontrado && <Button className="mt-5 min-h-11" variant="outline" onClick={() => void loteQuery.refetch()}>Tentar novamente</Button>}
        <div><Link href="/chamados" className="mt-4 inline-flex min-h-11 items-center gap-2 px-2 text-sm font-medium text-primary hover:underline"><ArrowLeft aria-hidden="true" className="size-4" />Voltar a Chamados</Link></div>
      </section>
    );
  }

  const lote = loteQuery.data;
  if (!lote) return null;
  const recusados = lote.itens.filter((item) => !item.realizado).length;
  const realizados = lote.itens.length - recusados;

  return (
    <div className="space-y-7">
      <div className="flex flex-col justify-between gap-5 lg:flex-row lg:items-end">
        <div className="space-y-3">
          <Link href="/chamados" className="inline-flex min-h-10 items-center gap-2 rounded-md text-sm font-medium text-muted-foreground hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-ring">
            <ArrowLeft aria-hidden="true" className="size-4" />Voltar a Chamados
          </Link>
          <div>
            <h1 className="mt-1 break-words text-3xl font-semibold tracking-tight text-balance">Auditoria do lote {lote.codigo_id_chamado}</h1>
            <p className="mt-2 break-words text-sm text-muted-foreground">Registrado em {dataPtBr(lote.data_registro)}{lote.nome_planilha && ` · ${lote.nome_planilha}`}</p>
          </div>
        </div>
        <a href={`/api/lote/export.xlsx?codigo=${encodeURIComponent(lote.codigo_id_chamado)}`} className="inline-flex min-h-11 items-center justify-center gap-2 self-start rounded-lg border border-border bg-card px-4 text-sm font-semibold text-foreground shadow-sm transition-colors hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring lg:self-auto">
          <Download aria-hidden="true" className="size-4" />Exportar XLSX
        </a>
      </div>

      <section className="grid gap-3 sm:grid-cols-3" aria-label="Resumo da auditoria">
        <Card><CardContent className="flex items-center gap-3 p-4"><span className="grid size-10 place-items-center rounded-lg bg-primary/10 text-primary"><FileSpreadsheet aria-hidden="true" className="size-5" /></span><div><p className="text-sm text-muted-foreground">Matrículas no chamado</p><p className="text-2xl font-semibold tabular-nums">{lote.total_matriculas}</p></div></CardContent></Card>
        <Card><CardContent className="flex items-center gap-3 p-4"><span className="grid size-10 place-items-center rounded-lg bg-emerald-500/10 text-emerald-700 dark:text-emerald-200"><span className="text-lg font-semibold">✓</span></span><div><p className="text-sm text-muted-foreground">Realizados</p><p className="text-2xl font-semibold tabular-nums">{realizados}</p></div></CardContent></Card>
        <Card><CardContent className="flex items-center gap-3 p-4"><span className="grid size-10 place-items-center rounded-lg bg-destructive/10 text-destructive"><XCircle aria-hidden="true" className="size-5" /></span><div><p className="text-sm text-muted-foreground">Recusados</p><p className="text-2xl font-semibold tabular-nums">{recusados}</p></div></CardContent></Card>
      </section>

      <section className="space-y-4" aria-labelledby="itens-heading">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <h2 id="itens-heading" className="text-xl font-semibold">Itens auditados</h2>
          {!podeAlterar && <Badge variant="outline">Somente leitura</Badge>}
        </div>
        {catalogosQuery.error && <p className="rounded-lg border border-amber-500/30 bg-amber-500/5 p-3 text-sm text-amber-800 dark:text-amber-200" role="status">Os nomes do catálogo não carregaram. IDs permanecem visíveis e você ainda pode consultar os itens.</p>}
        <ItensTable
          itens={lote.itens}
          atividadeNome={atividadeNome}
          motivoNome={motivoNome}
          podeAlterar={podeAlterar}
          alteracaoPendente={statusMutation.isPending}
          itemEmMutacao={statusMutation.isPending ? statusMutation.variables?.itemId : null}
          aoRecusar={(item) => setItemParaRecusar(item)}
          aoReabrir={reabrirItem}
        />
      </section>

      <Dialog open={itemParaRecusar !== null} onOpenChange={(open) => {
        if (!open && !statusMutation.isPending) {
          fecharRecusa();
        }
      }}>
        <DialogContent className="max-h-[min(90dvh,44rem)] max-w-lg overflow-y-auto" aria-labelledby="recusa-titulo" aria-describedby="recusa-descricao">
          <DialogHeader>
            <DialogTitle id="recusa-titulo">Recusar item</DialogTitle>
            <DialogDescription id="recusa-descricao">
              Matrícula {itemParaRecusar?.matricula}. Informe o motivo da recusa; a observação é opcional.
            </DialogDescription>
          </DialogHeader>
          <form className="space-y-4" onSubmit={recusarItem}>
            <div className="space-y-1.5">
              <label htmlFor="motivo-recusa" className="text-sm font-medium">Motivo <span aria-hidden="true" className="text-destructive">*</span></label>
              <select
                id="motivo-recusa"
                name="motivo_recusa_id"
                required
                autoFocus
                value={motivoId}
                onChange={(event) => setMotivoId(event.target.value)}
                disabled={catalogosQuery.isPending || motivos.length === 0 || statusMutation.isPending}
                className="flex min-h-12 w-full rounded-lg border border-input bg-background px-3 py-2 text-base focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:opacity-60 md:text-sm"
              >
                <option value="">Selecione o motivo</option>
                {motivos.map((motivo) => <option key={motivo.id} value={motivo.id}>{motivo.descricao}</option>)}
              </select>
              {catalogosQuery.isError && <p className="text-sm text-destructive" role="alert">Não foi possível carregar os motivos. Feche e tente novamente.</p>}
            </div>
            <div className="space-y-1.5">
              <label htmlFor="observacao-recusa" className="text-sm font-medium">Observação <span className="font-normal text-muted-foreground">(opcional)</span></label>
              <Textarea id="observacao-recusa" name="observacao" maxLength={2000} value={observacao} onChange={(event) => setObservacao(event.target.value)} placeholder="Registre um detalhe que ajude na revisão." disabled={statusMutation.isPending} />
              <p className="text-xs text-muted-foreground">{observacao.length}/2000 caracteres</p>
            </div>
            <DialogFooter className="sm:flex-row sm:justify-end">
              <Button type="button" variant="outline" className="min-h-11" disabled={statusMutation.isPending} onClick={fecharRecusa}>Cancelar</Button>
              <Button type="submit" variant="destructive" className="min-h-11" disabled={statusMutation.isPending || !motivoId || !motivos.length}>
                {statusMutation.isPending ? <LoaderCircle aria-hidden="true" className="size-4 animate-spin" /> : <XCircle aria-hidden="true" className="size-4" />}
                Confirmar recusa
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>
    </div>
  );
}
