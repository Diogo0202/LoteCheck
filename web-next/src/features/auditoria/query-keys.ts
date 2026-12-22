export const auditoriaKeys = {
  lote: (codigo: string) => ["lote", codigo] as const,
  historico: (itemId: number) => ["item-historico", itemId] as const,
  catalogos: ["catalogos"] as const,
};
