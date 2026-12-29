"use client";

import { ArrowRight } from "lucide-react";
import { useRouter } from "next/navigation";
import { QRCodeCanvas } from "qrcode.react";
import { useEffect, useState, type FormEvent } from "react";
import { Credito, Marca } from "@/components/painel-shell";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { ApiError, apiJson } from "@/lib/api/client";

type Estado =
  | { etapa: "senha" | "ativacao" | "totp" }
  | { etapa: "cadastro"; uri: string; chave: string }
  | { etapa: "autenticado"; codigos_recuperacao?: string[] };

export function LoginForm() {
  const router = useRouter();
  const [erro, setErro] = useState("");
  const [pendente, setPendente] = useState(false);
  const [estado, setEstado] = useState<Estado | null>(null);
  const [recuperando, setRecuperando] = useState(false);

  useEffect(() => {
    let ativo = true;
    void apiJson<Estado>("/api/segundo-fator").then((resultado) => {
      if (!ativo) return;
      if (resultado.etapa === "autenticado") router.replace("/");
      else setEstado(resultado);
    }).catch(() => {
      if (ativo) setEstado({ etapa: "senha" });
    });
    return () => { ativo = false; };
  }, [router]);

  function avancar(resultado: Estado) {
    setRecuperando(false);
    if (resultado.etapa === "autenticado" && !resultado.codigos_recuperacao) router.replace("/");
    else setEstado(resultado);
  }

  async function entrar(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const campos = new FormData(event.currentTarget);
    setPendente(true);
    setErro("");

    try {
      await apiJson("/sanctum/csrf-cookie");
      const resultado = await apiJson<Estado | { id: number }>("/api/login", {
        method: "POST",
        body: JSON.stringify({ email: campos.get("email"), password: campos.get("password") }),
      });
      avancar("etapa" in resultado ? resultado : { etapa: "autenticado" });
    } catch (error) {
      if (error instanceof ApiError && [401, 422].includes(error.status)) {
        setErro("Confira o e-mail e a senha.");
      } else {
        setErro(mensagem(error));
      }
    } finally {
      setPendente(false);
    }
  }

  async function enviarCodigo(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const codigo = new FormData(event.currentTarget).get("codigo");
    const acao = recuperando ? "recuperar" : estado?.etapa === "ativacao" ? "ativar" : "confirmar";
    setErro("");
    setPendente(true);
    try {
      const resultado = await apiJson<Estado>(`/api/segundo-fator/${acao}`, {
        method: "POST",
        body: JSON.stringify({ codigo }),
      });
      avancar(resultado);
    } catch (error) {
      if (error instanceof ApiError && [401, 419].includes(error.status)) {
        setEstado({ etapa: "senha" });
        setRecuperando(false);
        setErro("O tempo para confirmar o segundo fator acabou. Entre novamente.");
      } else {
        setErro(mensagem(error));
      }
    } finally {
      setPendente(false);
    }
  }

  async function cancelar() {
    setErro("");
    setPendente(true);
    try {
      await apiJson("/api/segundo-fator/cancelar", { method: "POST" });
      setEstado({ etapa: "senha" });
      setRecuperando(false);
    } catch (error) {
      if (error instanceof ApiError && error.status === 419) {
        setEstado({ etapa: "senha" });
        setRecuperando(false);
      } else {
        setErro(mensagem(error));
      }
    } finally {
      setPendente(false);
    }
  }

  const etapa = estado?.etapa;
  const codigoLongo = recuperando || etapa === "ativacao";
  const titulos = {
    senha: "Entrar no painel",
    ativacao: "Ativar o segundo fator",
    totp: recuperando ? "Recuperar acesso" : "Confirmar acesso",
    cadastro: "Cadastrar autenticador",
    autenticado: "Guardar códigos de recuperação",
  };

  return (
    <main className="grid min-h-dvh place-items-center px-4 py-10">
      <section className="w-full max-w-md overflow-hidden rounded-xl border border-border bg-card">
        <div className="border-b border-border bg-accent px-6 py-5 sm:px-8"><Marca /></div>
        <div className="px-6 py-7 sm:px-8">
          <h1 className="text-3xl font-semibold tracking-tight">{titulos[etapa ?? "senha"]}</h1>
          {!estado && <p className="mt-4 text-sm text-muted-foreground" role="status">Verificando a sessão…</p>}
          {etapa === "senha" && <form onSubmit={entrar} className="mt-6 grid gap-5">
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
          </form>}
          {(etapa === "ativacao" || etapa === "totp" || etapa === "cadastro") && (
            <div className="mt-4 grid gap-4">
              {etapa === "ativacao" && <p className="text-sm text-muted-foreground">Informe o código entregue pelo responsável pelo LoteCheck após a conferência da sua identidade.</p>}
              {etapa === "totp" && <p className="text-sm text-muted-foreground">
                {recuperando ? "Informe um código de recuperação guardado na configuração. Se perdeu todos os códigos, procure o responsável pelo LoteCheck." : "Digite o código de seis dígitos do seu aplicativo autenticador."}
              </p>}
              {estado?.etapa === "cadastro" && <>
                <p className="text-sm text-muted-foreground">Leia o QR code no seu aplicativo autenticador e informe o primeiro código de seis dígitos.</p>
                <div className="justify-self-center rounded-lg bg-white p-3">
                  <QRCodeCanvas value={estado.uri} size={168} marginSize={2} title="QR code do autenticador do LoteCheck" />
                </div>
                <details className="text-sm">
                  <summary className="cursor-pointer">Configurar com chave manual</summary>
                  <p className="mt-2 break-all select-all rounded-md border p-2 font-mono">{estado.chave}</p>
                </details>
              </>}
              <form key={recuperando ? "recuperacao" : etapa} onSubmit={enviarCodigo} className="grid gap-4">
                <div className="grid gap-2">
                  <label className="text-sm font-medium" htmlFor="codigo">
                    {recuperando ? "Código de recuperação" : etapa === "ativacao" ? "Código de ativação" : "Código do autenticador"}
                  </label>
                  <Input className="h-11 font-mono" id="codigo" name="codigo" type="text" required
                    inputMode={codigoLongo ? "text" : "numeric"} autoComplete={codigoLongo ? "off" : "one-time-code"}
                    spellCheck={false} maxLength={codigoLongo ? 50 : 6} pattern={codigoLongo ? undefined : "[0-9]{6}"} />
                </div>
                {erro && <p className="text-sm text-destructive" role="alert">{erro}</p>}
                <Button className="h-11 justify-between px-4" type="submit" disabled={pendente}>
                  {pendente ? "Verificando…" : "Confirmar"}
                  <ArrowRight aria-hidden="true" />
                </Button>
              </form>
              {etapa === "totp" && <Button variant="outline" disabled={pendente} onClick={() => {
                setErro("");
                setRecuperando(!recuperando);
              }}>
                {recuperando ? "Voltar ao código do autenticador" : "Usar código de recuperação"}
              </Button>}
              {etapa !== "cadastro" && <Button variant="ghost" disabled={pendente} onClick={() => void cancelar()}>Voltar ao login</Button>}
            </div>
          )}
          {estado?.etapa === "autenticado" && estado.codigos_recuperacao && (
            <div className="mt-4 grid gap-4">
              <p className="text-sm text-muted-foreground">Guarde estes códigos em local seguro. Eles aparecem só agora e cada um vale para uma recuperação.</p>
              <ul className="grid gap-1 rounded-lg border p-3 text-center font-mono text-xs sm:text-sm">
                {estado.codigos_recuperacao.map((codigo) => <li className="select-all" key={codigo}>{codigo}</li>)}
              </ul>
              <Button className="h-11" onClick={() => router.replace("/")}>Ir para o painel</Button>
            </div>
          )}
        </div>
        <footer className="border-t border-border px-6 py-3 text-right sm:px-8"><Credito /></footer>
      </section>
    </main>
  );
}

function mensagem(error: unknown): string {
  if (error instanceof ApiError && error.status === 429) return "Muitas tentativas. Aguarde um minuto antes de tentar de novo.";
  if (error instanceof ApiError && [409, 422].includes(error.status)) return error.message;
  return "Não foi possível confirmar o acesso. Tente de novo.";
}
