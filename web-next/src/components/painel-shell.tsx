"use client";

import { QueryClient, QueryClientProvider, useQueryClient } from "@tanstack/react-query";
import { ArrowRight, ClipboardCheck, LayoutDashboard, LogOut, Upload } from "lucide-react";
import Link from "next/link";
import { usePathname, useRouter } from "next/navigation";
import { useEffect, useState } from "react";
import { Button } from "@/components/ui/button";
import { ApiError, apiJson } from "@/lib/api/client";
import { useSessao } from "@/lib/api/sessao";

export function Marca() {
  return (
    <span className="inline-flex items-center gap-2.5 font-semibold tracking-tight">
      <span className="grid size-9 place-items-center rounded-lg bg-primary text-primary-foreground">
        <ClipboardCheck aria-hidden="true" className="size-5" />
      </span>
      LoteCheck
    </span>
  );
}

export function Credito() {
  return (
    <a className="text-xs text-muted-foreground underline-offset-4 hover:underline"
      href="https://deerflow.tech" target="_blank" rel="noreferrer">
      Created By Deerflow
    </a>
  );
}

function Navegacao({ children }: { children: React.ReactNode }) {
  const sessao = useSessao();
  const router = useRouter();
  const pathname = usePathname();
  const queryClient = useQueryClient();
  const [saindo, setSaindo] = useState(false);
  const [erroSaida, setErroSaida] = useState(false);
  const sessaoExpirada = sessao.error instanceof ApiError && sessao.error.status === 401;

  useEffect(() => {
    if (sessaoExpirada) router.replace("/login");
  }, [router, sessaoExpirada]);

  async function sair() {
    setSaindo(true);
    setErroSaida(false);
    try {
      await apiJson("/api/logout", { method: "POST" });
      queryClient.clear();
      router.replace("/login");
    } catch (error) {
      if (error instanceof ApiError && error.status === 401) {
        queryClient.clear();
        router.replace("/login");
        return;
      }
      setErroSaida(true);
      setSaindo(false);
    }
  }

  if (sessaoExpirada || sessao.isPending || saindo) {
    return <p className="mx-auto max-w-7xl p-6 text-muted-foreground" role="status">
      {saindo ? "Encerrando a sessão…" : "Verificando a sessão…"}
    </p>;
  }

  if (sessao.isError) {
    return <main className="mx-auto max-w-7xl space-y-4 p-6">
      <p role="alert">Não foi possível verificar a sessão.</p>
      <Button onClick={() => void sessao.refetch()}>Tentar novamente</Button>
    </main>;
  }

  const links = [{ href: "/", label: "Painel", icon: LayoutDashboard }];
  if (sessao.data.papel === "analista") {
    links.push({ href: "/novo-lote", label: "Novo lote", icon: Upload });
  }

  return (
    <div className="flex min-h-dvh flex-col">
      <a href="#conteudo" className="sr-only focus:not-sr-only focus:m-2 focus:self-start">
        Ir para o conteúdo <ArrowRight className="inline size-4" aria-hidden="true" />
      </a>
      <header className="border-b border-border bg-card">
        <div className="mx-auto flex max-w-7xl flex-wrap items-center gap-x-6 gap-y-2 px-4 py-3 sm:px-8">
          <Link href="/" aria-label="LoteCheck, painel"><Marca /></Link>
          <nav aria-label="Principal" className="order-last flex basis-full items-center gap-1 sm:order-none sm:basis-auto">
            {links.map(({ href, label, icon: Icon }) => (
              <Link key={href} href={href} aria-current={pathname === href ? "page" : undefined}
                className="inline-flex min-h-10 items-center gap-2 rounded-lg px-3 text-sm font-medium text-muted-foreground hover:bg-muted hover:text-foreground aria-[current=page]:bg-accent aria-[current=page]:text-accent-foreground">
                <Icon className="size-4" aria-hidden="true" />
                {label}
              </Link>
            ))}
          </nav>
          <div className="ml-auto flex items-center gap-2 sm:gap-4">
            <span className="hidden max-w-48 truncate text-sm text-muted-foreground sm:inline">
              {sessao.data.nome}
            </span>
            <Button variant="ghost" className="min-h-10 px-3" onClick={() => void sair()}>
              <LogOut aria-hidden="true" />
              Sair
            </Button>
          </div>
          {erroSaida && <p role="alert" className="basis-full text-right text-sm text-destructive">Tente sair novamente.</p>}
        </div>
      </header>
      <main id="conteudo" className="mx-auto w-full max-w-7xl flex-1 px-4 py-7 sm:px-8 sm:py-10">
        {children}
      </main>
      <footer className="mx-auto w-full max-w-7xl px-4 py-4 text-right sm:px-8"><Credito /></footer>
    </div>
  );
}

export function PainelShell({ children }: { children: React.ReactNode }) {
  const [queryClient] = useState(() => new QueryClient({
    defaultOptions: { queries: { retry: false } },
  }));
  return (
    <QueryClientProvider client={queryClient}>
      <Navegacao>{children}</Navegacao>
    </QueryClientProvider>
  );
}
