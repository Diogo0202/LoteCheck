"use client";

import { QueryClient, QueryClientProvider, useQueryClient } from "@tanstack/react-query";
import { ArrowRight, ClipboardCheck, LayoutDashboard, LogOut, Menu, Ticket, UserRound } from "lucide-react";
import Link from "next/link";
import { usePathname, useRouter } from "next/navigation";
import { useEffect, useState } from "react";
import { Button } from "@/components/ui/button";
import { Sheet, SheetClose, SheetContent, SheetTitle, SheetTrigger } from "@/components/ui/sheet";
import { ApiError, apiJson } from "@/lib/api/client";
import { useSessao } from "@/lib/api/sessao";

const links = [
  { href: "/", label: "Dashboard", icon: LayoutDashboard },
  { href: "/chamados", label: "Chamados", icon: Ticket },
  { href: "/perfil", label: "Perfil", icon: UserRound },
];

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
  return null;
}

function Navegacao({ children }: { children: React.ReactNode }) {
  const sessao = useSessao();
  const router = useRouter();
  const pathname = usePathname();
  const queryClient = useQueryClient();
  const [saindo, setSaindo] = useState(false);
  const [erroSaida, setErroSaida] = useState(false);
  const [menuAberto, setMenuAberto] = useState(false);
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

  const navegacao = (
    <nav aria-label="Principal" className="flex min-h-0 flex-1 flex-col gap-1 overflow-y-auto">
      {links.map(({ href, label, icon: Icon }) => {
        const ativo = pathname === href || (href === "/chamados" && (pathname === "/novo-lote" || pathname.startsWith("/auditoria/")));
        return (
          <Link key={href} href={href} aria-current={ativo ? (pathname === href ? "page" : "location") : undefined}
            onClick={() => setMenuAberto(false)}
            className="flex min-h-11 items-center gap-3 rounded-lg border border-transparent px-3 text-sm font-medium text-muted-foreground transition-colors hover:bg-muted hover:text-foreground aria-[current]:border-primary/10 aria-[current]:bg-accent aria-[current]:text-accent-foreground">
            <Icon className="size-[18px] shrink-0" aria-hidden="true" />
            {label}
          </Link>
        );
      })}
      <div className="mt-auto border-t pt-3">
        <span className="block truncate px-3 pb-1 text-xs text-muted-foreground">{sessao.data.nome}</span>
        <Button variant="ghost" className="min-h-11 w-full justify-start gap-3 px-3" onClick={() => void sair()}>
          <LogOut aria-hidden="true" />
          Sair
        </Button>
        {erroSaida && <p role="alert" className="px-3 pb-2 text-sm text-destructive">Tente sair novamente.</p>}
      </div>
    </nav>
  );

  return (
    <div className="flex min-h-dvh min-w-0 flex-col lg:pl-[14rem]">
      <a href="#conteudo" className="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-3 focus:z-[60] focus:rounded-lg focus:bg-card focus:p-3">
        Ir para o conteúdo <ArrowRight className="inline size-4" aria-hidden="true" />
      </a>
      <aside className="fixed inset-y-5 left-5 z-30 hidden w-[12.75rem] flex-col gap-7 rounded-2xl border bg-card p-3 shadow-sm lg:flex">
        <Link href="/" className="self-start p-1" aria-label="LoteCheck, dashboard"><Marca /></Link>
        {navegacao}
      </aside>
      <header className="sticky top-0 z-30 flex items-center gap-3 border-b bg-card/95 px-4 py-2.5 backdrop-blur lg:hidden">
        <Sheet open={menuAberto} onOpenChange={setMenuAberto}>
          <SheetTrigger render={<Button variant="outline" size="icon" className="size-11" />}
            aria-label="Abrir menu">
            <Menu aria-hidden="true" />
          </SheetTrigger>
          <SheetContent side="left" className="w-[min(18rem,calc(100vw-2rem))] gap-6 p-4 lg:hidden" showCloseButton={false}>
            <div className="flex items-center justify-between gap-2">
              <SheetTitle><Marca /></SheetTitle>
              <SheetClose render={<Button variant="ghost" className="min-h-11" />}>Fechar</SheetClose>
            </div>
            {navegacao}
          </SheetContent>
        </Sheet>
        <Link href="/" aria-label="LoteCheck, dashboard"><Marca /></Link>
      </header>
      <main id="conteudo" tabIndex={-1} className="mx-auto w-full max-w-[90rem] flex-1 px-4 py-7 sm:px-8 sm:py-10">
        {children}
      </main>
      <footer className="mx-auto w-full max-w-[90rem] px-4 py-4 text-right sm:px-8"><Credito /></footer>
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
