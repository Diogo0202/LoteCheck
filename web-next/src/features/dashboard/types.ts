export type Janela = {
  dias: number;
  inicio: string;
  fim: string;
};

export type SupervisorResumo = {
  supervisor_id: number;
  nome: string;
  total_itens: number | string;
  realizados: number | string;
  recusados: number | string;
  taxa_realizacao: number | string;
  posicao?: number;
};

export type DiaResumo = {
  data: string;
  dia_semana: number;
  nome_dia: string;
  total_itens: number | string;
  realizados: number | string;
  recusados: number | string;
};

type VolumeMatriculas = { total_matriculas: number };
type MotivoSolicitado = VolumeMatriculas & { motivo: string };
type PessoaPorVolume = VolumeMatriculas & { id: number; nome: string };

export type SolicitacoesResumo = VolumeMatriculas & {
  dia_recorde: (VolumeMatriculas & { data: string }) | null;
  motivo_dia_recorde: MotivoSolicitado | null;
  motivo_lider: MotivoSolicitado | null;
  supervisores: PessoaPorVolume[];
  autor_lider: PessoaPorVolume | null;
};

export type DashboardData = {
  janela: Janela;
  solicitacoes: SolicitacoesResumo;
  kpis: {
    total_itens: number | string;
    realizados: number | string;
    recusados: number | string;
    taxa_realizacao: number | string;
    dia_recorde: (DiaResumo & { total_itens: number | string }) | null;
    ajuste_top: { motivo_recusa_id: number; descricao: string; total_itens: number | string } | null;
    supervisor_lider: SupervisorResumo | null;
  };
  ranking_supervisores: SupervisorResumo[];
  top_atividades_realizadas: {
    atividade_id: number;
    nome: string;
    total_itens: number | string;
    menores_5_minutos: number | string;
  }[];
  por_dia_semana: (Omit<DiaResumo, "data">)[];
  evolucao_diaria: DiaResumo[];
};

export type HistoricoSupervisorData = {
  janela: Janela;
  supervisor: { supervisor_id: number; nome: string };
  totais: {
    total_itens: number | string;
    realizados: number | string;
    recusados: number | string;
    taxa_realizacao: number | string;
    total_lotes: number | string;
  };
  lotes: {
    codigo: string;
    data_inicio: string;
    data_fim: string;
    total_itens: number | string;
    realizados: number | string;
    recusados: number | string;
    taxa_realizacao: number | string;
  }[];
};

export type ItemLote = {
  id: number;
  linha_planilha: number | null;
  matricula: string;
  celula: string | null;
  data_atividade: string;
  hora_inicio: string | null;
  hora_fim: string | null;
  atividade_id: number | null;
  atividade_nome?: string;
  atividade?: { id?: number; nome: string } | string;
  motivo_ajuste: string | null;
  realizado: boolean;
  motivo_recusa_id: number | null;
  motivo_recusa?: { id?: number; descricao: string } | string | null;
  observacao: string | null;
  versao: number;
  duracao_min?: number | null;
  flag_menor_5min?: boolean;
};

export type LoteDetalhe = {
  data: {
    id: number;
    codigo_id_chamado: string;
    supervisor_id: number;
    data_registro: string;
    criado_por: number;
    total_itens: number;
    itens: ItemLote[];
  };
};
