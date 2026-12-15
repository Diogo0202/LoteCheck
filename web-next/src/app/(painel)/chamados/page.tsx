"use client";

import { useState, type FormEvent } from "react";
import { Search } from "lucide-react";
import { useRouter } from "next/navigation";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { useSessao } from "@/lib/api/sessao";
import { ListaChamados } from "@/features/chamados/lista-chamados";
import { ImportarPlanilha } from "@/features/ingestao/importar-planilha";

export default function ChamadosPage() {
  const { data: usuario } = useSessao();
  const router = useRouter();
  const [codigoLote, setCodigoLote] = useState("");
  const [pagina, setPagina] = useState(1);

  function abrirLote(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const codigo = codigoLote.trim();
    if (codigo) router.push(`/auditoria/${encodeURIComponent(codigo)}`);
  }

  return (
    <div className="space-y-7">
      <h1 className="text-3xl font-semibold tracking-tight sm:text-4xl">Chamados</h1>
      {usuario?.papel === "analista" && <ImportarPlanilha aoRegistrar={() => setPagina(1)} />}
      <ListaChamados pagina={pagina} aoMudarPagina={setPagina}>
        <form onSubmit={abrirLote} className="flex max-w-lg flex-wrap items-end gap-2">
          <div className="min-w-40 flex-1 space-y-2">
            <label htmlFor="codigo-lote" className="text-sm font-medium">Localizar pelo código</label>
            <Input id="codigo-lote" value={codigoLote} onChange={(event) => setCodigoLote(event.target.value)}
              placeholder="tkt-123456789" autoComplete="off" className="min-h-11" />
          </div>
          <Button type="submit" variant="outline" disabled={!codigoLote.trim()} className="min-h-11 px-4">
            <Search aria-hidden="true" /> Abrir chamado
          </Button>
        </form>
      </ListaChamados>
    </div>
  );
}
