export type ApiResponse<T> = {
  data: T;
};

export type ItemChamado = {
  id: number;
  linha_planilha: number | null;
  matricula: string;
  celula: string | null;
  data_atividade: string;
  hora_inicio: string | null;
  hora_fim: string | null;
  atividade_id: number | null;
  motivo_ajuste: string | null;
  realizado: boolean;
  motivo_recusa_id: number | null;
  observacao: string | null;
  versao: number;
  duracao_min: number | null;
  flag_menor_5min: boolean;
};

export type LoteAuditoria = {
  id: number;
  codigo_id_chamado: string;
  supervisor_id: number;
  data_registro: string;
  criado_por: number;
  nome_planilha: string | null;
  total_matriculas: number;
  total_itens: number;
  itens: ItemChamado[];
};

export type EntradaHistorico = {
  versao: number;
  realizado_anterior: boolean;
  realizado_novo: boolean;
  motivo_recusa_id: number | null;
  observacao: string | null;
  autor_id: number;
  autor_nome: string | null;
  ocorrido_em: string;
};

export type CatalogosAuditoria = {
  atividades: Array<{ id: number; nome: string }>;
  motivos_recusa: Array<{ id: number; descricao: string }>;
  supervisores: Array<{ id: number; nome: string }>;
};

export type AlterarStatusPayload = {
  realizado: boolean;
  motivo_recusa_id?: number;
  observacao?: string;
  versao: number;
};
