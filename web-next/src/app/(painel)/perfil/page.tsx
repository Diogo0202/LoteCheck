"use client";

import { UserRound } from "lucide-react";
import { Card, CardContent } from "@/components/ui/card";
import { useSessao } from "@/lib/api/sessao";

export default function PerfilPage() {
  const { data: usuario } = useSessao();
  if (!usuario) return null;

  return (
    <div className="space-y-7">
      <h1 className="text-3xl font-semibold tracking-tight sm:text-4xl">Perfil</h1>
      <Card className="max-w-2xl [--card-spacing:--spacing(5)]">
        <CardContent>
          <div className="flex items-center gap-3 border-b pb-5">
            <UserRound aria-hidden="true" className="size-11 shrink-0 rounded-xl bg-accent p-2.5 text-primary" />
            <h2 className="min-w-0 break-words text-lg font-semibold">{usuario.nome}</h2>
          </div>
          <dl className="mt-5 grid gap-5 sm:grid-cols-2">
            <div className="min-w-0">
              <dt className="text-sm text-muted-foreground">E-mail</dt>
              <dd className="mt-1 break-all font-medium">{usuario.email}</dd>
            </div>
            <div>
              <dt className="text-sm text-muted-foreground">Tipo de acesso</dt>
              <dd className="mt-1 font-medium">{usuario.papel === "analista" ? "Analista" : "Gestor"}</dd>
            </div>
          </dl>
          <dl className="mt-5 border-t pt-5">
            <dt className="text-sm text-muted-foreground">Matrículas registradas por você</dt>
            <dd className="mt-1 text-2xl font-semibold tabular-nums">{usuario.total_matriculas.toLocaleString("pt-BR")}</dd>
          </dl>
        </CardContent>
      </Card>
    </div>
  );
}
