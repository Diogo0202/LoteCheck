"use client";

import { useMemo, useState, type FormEvent } from "react";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { Check, FileSpreadsheet, LoaderCircle, Upload } from "lucide-react";
import Link from "next/link";
import { Button, buttonVariants } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { ApiError, apiJson } from "@/lib/api/client";
import { sessaoKey } from "@/lib/api/sessao";
import { lerArquivoPlanilha, MAX_BYTES, mensagemLimiteBytes, normalizarNomeAtividade, type AtividadeCatalogo, type ErroImportacao, type ResultadoImportacao } from "./parser";

type Catalogos = { atividades: AtividadeCatalogo[]; supervisores: { id: number; nome: string }[] };
type LoteCriado = { codigo_id_chamado: string; total_matriculas: number; nome_planilha: string };

const FORMATO_CHAMADO = /^tkt-[0-9]{9}$/i;
const PREVIA_LIMITE = 80;
const CAMPOS: Record<string, string> = {
  matricula: "Matrícula", data_atividade: "Dia", motivo_ajuste: "Motivo da pausa",
  hora_inicio: "Hora de início", hora_fim: "Hora de fim", atividade_id: "Atividade", celula: "Célula",
};

export function ImportarPlanilha({ aoRegistrar }: { aoRegistrar: () => void }) {
  const queryClient = useQueryClient();
  const catalogos = useQuery({
    queryKey: ["catalogos"],
    queryFn: ({ signal }) => apiJson<Catalogos>("/api/catalogos", { signal }),
    staleTime: 60_000,
  });
  const [arquivo, setArquivo] = useState("");
  const [resultado, setResultado] = useState<ResultadoImportacao | null>(null);
  const [lendo, setLendo] = useState(false);
  const [enviando, setEnviando] = useState(false);
  const [supervisor, setSupervisor] = useState("");
  const [codigo, setCodigo] = useState("");
  const [associacoes, setAssociacoes] = useState<Partial<Record<string, number>>>({});
  const [erroEnvio, setErroEnvio] = useState<{ mensagem: string; erros: ErroImportacao[] } | null>(null);
  const [lote, setLote] = useState<LoteCriado | null>(null);
  const matriculas = useMemo(() => new Set(resultado?.itens.map((item) => item.matricula)).size, [resultado]);
  const atividadesPendentes = useMemo(() => {
    const nomes = new Map<string, string>();
    for (const item of resultado?.itens ?? []) {
      if (item.atividade_origem && item.atividade_id === null) {
        nomes.set(normalizarNomeAtividade(item.atividade_origem), item.atividade_origem);
      }
    }
    return [...nomes];
  }, [resultado]);
  const codigoLimpo = codigo.trim();
  const codigoValido = FORMATO_CHAMADO.test(codigoLimpo);
  const supervisorValido = /[\p{L}\p{N}]/u.test(supervisor.trim());
  const planilhaValida = resultado !== null && resultado.erros.length === 0 && resultado.itens.length > 0;
  const podeEnviar = planilhaValida && codigoValido && supervisorValido && !enviando &&
    atividadesPendentes.every(([chave]) => associacoes[chave] !== undefined);

  async function selecionar(planilha?: File) {
    if (!planilha || lendo || enviando || !catalogos.data) return;
    setArquivo(planilha.name);
    setResultado(null);
    setAssociacoes({});
    setErroEnvio(null);
    setLote(null);
    setSupervisor("");
    setCodigo("");

    if (!/\.xlsx?$/i.test(planilha.name)) {
      setResultado({ itens: [], erros: [{ linha: 0, campo: "arquivo", erro: "Escolha um arquivo Excel .xlsx ou .xls." }] });
      return;
    }

    if (planilha.size > MAX_BYTES) {
      setResultado({ itens: [], erros: [{ linha: 0, campo: "arquivo", erro: mensagemLimiteBytes() }] });
      return;
    }

    setLendo(true);
    try {
      setResultado(lerArquivoPlanilha(await planilha.arrayBuffer(), catalogos.data.atividades));
    } catch {
      setResultado({ itens: [], erros: [{ linha: 0, campo: "arquivo", erro: "O arquivo não pôde ser lido como planilha Excel." }] });
    } finally {
      setLendo(false);
    }
  }

  async function enviar(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!podeEnviar || !resultado) return;
    setEnviando(true);
    setErroEnvio(null);
    try {
      const itens = resultado.itens.map((item) => ({
        linha_planilha: item.linha_planilha,
        matricula: item.matricula,
        celula: item.celula,
        data_atividade: item.data_atividade,
        hora_inicio: item.hora_inicio,
        hora_fim: item.hora_fim,
        atividade_id: item.atividade_id ?? associacoes[normalizarNomeAtividade(item.atividade_origem)] ?? null,
        motivo_ajuste: item.motivo_ajuste,
      }));
      const resposta = await apiJson<{ data: LoteCriado }>("/api/lotes", {
        method: "POST",
        body: JSON.stringify({ codigo_id_chamado: codigoLimpo.toLowerCase(), supervisor_nome: supervisor.trim(), nome_planilha: arquivo, itens }),
      });
      setLote(resposta.data);
      setResultado(null);
      aoRegistrar();
      void queryClient.invalidateQueries({ queryKey: ["chamados"] });
      void queryClient.invalidateQueries({ queryKey: ["dashboard"] });
      void queryClient.invalidateQueries({ queryKey: ["historico-supervisor"] });
      void queryClient.invalidateQueries({ queryKey: ["catalogos"] });
      void queryClient.invalidateQueries({ queryKey: sessaoKey });
    } catch (erro) {
      if (erro instanceof ApiError) {
        const detalhes = erro.details as { erros?: ErroImportacao[]; errors?: Record<string, string[]> } | null;
        const mensagens = detalhes?.errors;
        setErroEnvio({
          mensagem: mensagens?.codigo_id_chamado?.[0] ?? mensagens?.supervisor_nome?.[0] ?? mensagens?.nome_planilha?.[0] ?? mensagens?.itens?.[0] ?? erro.message,
          erros: detalhes?.erros ?? [],
        });
      } else {
        setErroEnvio({ mensagem: "Não foi possível registrar o chamado. Tente novamente.", erros: [] });
      }
    } finally {
      setEnviando(false);
    }
  }

  const bloqueado = lendo || enviando || !catalogos.data;

  return (
    <Card className="[--card-spacing:--spacing(5)]">
      <CardHeader className="border-b">
        <CardTitle><h2>Incluir planilha</h2></CardTitle>
        <CardDescription>A primeira aba deve ter as colunas Matrícula, Dia e Motivo da pausa.</CardDescription>
      </CardHeader>
      <CardContent className="space-y-5">
        <div onDragOver={(event) => event.preventDefault()} onDrop={(event) => {
          event.preventDefault();
          if (bloqueado) return;
          if (event.dataTransfer.files.length === 1) void selecionar(event.dataTransfer.files[0]);
        }} className="space-y-3 rounded-xl border border-dashed bg-muted/35 p-4 sm:p-5">
          <div className="flex items-center gap-3">
            <FileSpreadsheet className="size-9 shrink-0 rounded-lg bg-accent p-2 text-primary" aria-hidden="true" />
            <div className="min-w-0">
              <label htmlFor="planilha-chamado" className="block font-medium">Planilha Excel</label>
              <p className="break-words text-xs text-muted-foreground">{lendo ? "Lendo planilha…" : "Selecione ou arraste um arquivo .xlsx ou .xls."}</p>
            </div>
          </div>
          <Input id="planilha-chamado" type="file" accept=".xlsx,.xls" disabled={bloqueado}
            className="min-h-11 max-w-md bg-card" onChange={(event) => {
              const planilha = event.currentTarget.files?.[0];
              event.currentTarget.value = "";
              void selecionar(planilha);
            }} />
          {arquivo && <p className="break-words text-sm text-muted-foreground" role="status">{arquivo}</p>}
        </div>

        {catalogos.isPending && <p role="status" className="text-sm text-muted-foreground">Carregando catálogos…</p>}
        {catalogos.isError && !catalogos.data && (
          <div className="flex flex-wrap items-center gap-3">
            <p role="alert" className="text-sm">Não foi possível carregar os catálogos.</p>
            <Button variant="outline" onClick={() => void catalogos.refetch()}>Tentar novamente</Button>
          </div>
        )}

        {resultado && resultado.erros.length > 0 && (
          <AvisoErros mensagem="Planilha inválida. Corrija os campos abaixo e envie o arquivo novamente." erros={resultado.erros} />
        )}

        {lote && (
          <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-primary/20 bg-accent p-4">
            <div role="status" className="min-w-0">
              <p className="flex items-center gap-2 font-semibold"><Check aria-hidden="true" className="size-4 shrink-0" /> {lote.codigo_id_chamado} registrado</p>
              <p className="mt-1 break-words text-sm">{lote.nome_planilha} · {rotuloMatriculas(lote.total_matriculas)}</p>
            </div>
            <Link className={buttonVariants({ variant: "outline" })} href={`/auditoria/${encodeURIComponent(lote.codigo_id_chamado)}`}>Abrir chamado registrado</Link>
          </div>
        )}

        {planilhaValida && (
          <form onSubmit={enviar} className="space-y-5">
            <div className="grid gap-4 sm:grid-cols-2">
              <label className="space-y-2 font-medium" htmlFor="supervisor-chamado">
                Nome do supervisor
                <Input id="supervisor-chamado" list="supervisores-chamado" value={supervisor} maxLength={255} required
                  autoComplete="off" className="mt-2 min-h-11" onChange={(event) => setSupervisor(event.target.value)} />
                <datalist id="supervisores-chamado">
                  {catalogos.data?.supervisores.map((pessoa) => <option key={pessoa.id} value={pessoa.nome} />)}
                </datalist>
              </label>
              <label className="space-y-2 font-medium" htmlFor="tkt-chamado">
                Chamado
                <Input id="tkt-chamado" value={codigo} placeholder="tkt-123456789" required
                  autoComplete="off" spellCheck={false} aria-invalid={codigo !== "" && !codigoValido}
                  aria-describedby="formato-tkt" className="mt-2 min-h-11" onChange={(event) => setCodigo(event.target.value)} />
                <span id="formato-tkt" className={codigo !== "" && !codigoValido ? "block text-xs text-destructive" : "block text-xs text-muted-foreground"}>
                  Informe tkt- seguido de 9 números.
                </span>
              </label>
            </div>

            {atividadesPendentes.length > 0 && (
              <div className="grid gap-3 rounded-lg border p-4 sm:grid-cols-2">
                <p className="font-medium sm:col-span-2">Associe as atividades informadas ao catálogo</p>
                {atividadesPendentes.map(([chave, nome]) => (
                  <label key={chave} className="space-y-2">
                    <span className="block break-words">{nome}</span>
                    <select className="min-h-10 w-full rounded-lg border bg-card px-2" required value={associacoes[chave] ?? ""}
                      onChange={(event) => {
                        const valor = Number(event.target.value) || undefined;
                        setAssociacoes((atuais) => ({ ...atuais, [chave]: valor }));
                      }}>
                      <option value="">Selecione uma atividade</option>
                      {catalogos.data?.atividades.map((atividade) => <option key={atividade.id} value={atividade.id}>{atividade.nome}</option>)}
                    </select>
                  </label>
                ))}
              </div>
            )}

            <details className="rounded-lg border p-3">
              <summary className="cursor-pointer font-medium">Prévia da planilha · {rotuloMatriculas(matriculas)}</summary>
              <Table className="mt-3 min-w-[30rem]">
                <TableHeader><TableRow><TableHead>Linha</TableHead><TableHead>Matrícula</TableHead><TableHead>Dia</TableHead><TableHead>Motivo da pausa</TableHead></TableRow></TableHeader>
                <TableBody>
                  {resultado.itens.slice(0, PREVIA_LIMITE).map((item) => (
                    <TableRow key={item.linha_planilha}>
                      <TableCell>{item.linha_planilha}</TableCell><TableCell>{item.matricula}</TableCell>
                      <TableCell>{item.data_atividade.split("-").reverse().join("/")}</TableCell><TableCell className="whitespace-normal">{item.motivo_ajuste}</TableCell>
                    </TableRow>
                  ))}
                </TableBody>
              </Table>
              {resultado.itens.length > PREVIA_LIMITE && <p className="mt-2 text-xs text-muted-foreground">Primeiras {PREVIA_LIMITE} de {resultado.itens.length} linhas.</p>}
            </details>

            {erroEnvio && <AvisoErros mensagem={erroEnvio.mensagem} erros={erroEnvio.erros} />}

            <Button type="submit" disabled={!podeEnviar} className="min-h-11 px-4">
              {enviando ? <LoaderCircle className="animate-spin" aria-hidden="true" /> : <Upload aria-hidden="true" />}
              {enviando ? "Registrando…" : "Registrar chamado"}
            </Button>
          </form>
        )}
      </CardContent>
    </Card>
  );
}

function rotuloMatriculas(total: number) {
  return `${total.toLocaleString("pt-BR")} ${total === 1 ? "matrícula" : "matrículas"}`;
}

function AvisoErros({ mensagem, erros }: { mensagem: string; erros: ErroImportacao[] }) {
  return (
    <div role="alert" className="space-y-2 rounded-lg border border-destructive/30 bg-destructive/5 p-4">
      <p className="font-semibold text-destructive">{mensagem}</p>
      {erros.length > 0 && (
        <ul className="max-h-56 space-y-1 overflow-auto text-sm">
          {erros.map((erro, indice) => <li key={indice}>{erro.linha > 0 && `Linha ${erro.linha} · `}{CAMPOS[erro.campo] && `${CAMPOS[erro.campo]} · `}{erro.erro}</li>)}
        </ul>
      )}
    </div>
  );
}
