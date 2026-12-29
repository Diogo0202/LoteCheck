import { PainelShell } from "@/components/painel-shell";
import { cookies, headers } from "next/headers";
import { redirect } from "next/navigation";

export default async function PainelLayout({ children }: { children: React.ReactNode }) {
  const sessionCookie = process.env.LOTECHECK_SESSION_COOKIE ?? "lotecheck-session";
  if (!(await cookies()).has(sessionCookie)) {
    redirect("/login");
  }

  const requisicao = await headers();
  const api = (process.env.LOTECHECK_API_URL ?? "http://127.0.0.1:8000").replace(/\/$/, "");
  const sessao = await fetch(`${api}/api/sessao`, {
    cache: "no-store",
    redirect: "error",
    headers: {
      Accept: "application/json",
      Cookie: requisicao.get("cookie") ?? "",
      Referer: `https://${requisicao.get("host")}/`,
    },
  });
  if (sessao.status === 401) redirect("/login");
  if (!sessao.ok) throw new Error("Não foi possível verificar a sessão.");

  return <PainelShell>{children}</PainelShell>;
}
