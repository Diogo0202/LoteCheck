"use client";

import { useQuery } from "@tanstack/react-query";
import { apiJson } from "@/lib/api/client";

export type Usuario = {
  id: number;
  nome: string;
  email: string;
  papel: "analista" | "gestor";
  total_matriculas: number;
};

export const sessaoKey = ["sessao"] as const;

export function useSessao() {
  return useQuery({
    queryKey: sessaoKey,
    queryFn: ({ signal }) => apiJson<Usuario>("/api/me", { signal }),
    staleTime: 60_000,
    retry: false,
  });
}
