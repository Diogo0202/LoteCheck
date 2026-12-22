"use client";

import { ArrowRight } from "lucide-react";
import { useRouter } from "next/navigation";
import { useState, type FormEvent } from "react";
import { Credito, Marca } from "@/components/painel-shell";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { ApiError, apiJson } from "@/lib/api/client";

export function LoginForm() {
  const router = useRouter();
  const [erro, setErro] = useState("");
  const [pendente, setPendente] = useState(false);

  async function enviar(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const campos = new FormData(event.currentTarget);
    setPendente(true);
    setErro("");

    try {
      await apiJson("/sanctum/csrf-cookie");
      await apiJson("/api/login", {
        method: "POST",
        body: JSON.stringify({ email: campos.get("email"), password: campos.get("password") }),
      });
      router.replace("/");
    } catch (error) {
      setErro(error instanceof ApiError && [401, 422].includes(error.status)
        ? "Confira o e-mail e a senha."
        : "Não foi possível entrar. Tente de novo.");
      setPendente(false);
    }
  }

  return (
    <main className="grid min-h-dvh place-items-center px-4 py-10">
      <section className="w-full max-w-md overflow-hidden rounded-xl border border-border bg-card">
        <div className="border-b border-border bg-accent px-6 py-5 sm:px-8"><Marca /></div>
        <div className="px-6 py-7 sm:px-8">
          <h1 className="text-3xl font-semibold tracking-tight">Entrar no painel</h1>
          <form onSubmit={enviar} className="mt-6 grid gap-5">
            <div className="grid gap-2">
              <label className="text-sm font-medium" htmlFor="email">E-mail</label>
              <Input className="h-11" id="email" name="email" type="email" autoComplete="username" required />
            </div>
            <div className="grid gap-2">
              <label className="text-sm font-medium" htmlFor="password">Senha</label>
              <Input className="h-11" id="password" name="password" type="password" autoComplete="current-password" required />
            </div>
            {erro && <p className="text-sm text-destructive" role="alert">{erro}</p>}
            <Button className="h-11 justify-between px-4" type="submit" disabled={pendente}>
              {pendente ? "Entrando…" : "Entrar"}
              <ArrowRight aria-hidden="true" />
            </Button>
          </form>
        </div>
        <footer className="border-t border-border px-6 py-3 text-right sm:px-8"><Credito /></footer>
      </section>
    </main>
  );
}
