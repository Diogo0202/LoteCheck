import * as XLSX from "xlsx";

export type CabecalhoPlanilha =
  | "matricula"
  | "celula"
  | "data_atividade"
  | "hora_inicio"
  | "hora_fim"
  | "atividade"
  | "motivo_ajuste";

export type AtividadeCatalogo = { id: number; nome: string };

export type ItemImportacao = {
  linha_planilha: number;
  matricula: string;
  celula: string | null;
  data_atividade: string;
  hora_inicio: string | null;
  hora_fim: string | null;
  atividade_id: number | null;
  atividade_origem: string;
  motivo_ajuste: string;
  duracao_min: number | null;
  menor_que_cinco: boolean;
};

export type ErroImportacao = {
  linha: number;
  campo: string;
  erro: string;
};

export type ResultadoImportacao = {
  itens: ItemImportacao[];
  erros: ErroImportacao[];
};

function limite(valor: string | undefined, padrao: number): number {
  const numero = Number(valor);
  return Number.isInteger(numero) && numero > 0 ? numero : padrao;
}

// Devem casar com IMPORTACAO_* da API (config/importacao.php).
export const MAX_BYTES = limite(process.env.NEXT_PUBLIC_IMPORTACAO_MAX_BYTES, 5_242_880);
export const MAX_ITENS = limite(process.env.NEXT_PUBLIC_IMPORTACAO_MAX_ITENS, 5000);
export const MAX_TEXTO = limite(process.env.NEXT_PUBLIC_IMPORTACAO_MAX_TEXTO, 1000);

export function mensagemLimiteBytes(): string {
  return `O arquivo excede o limite de ${(MAX_BYTES / 1_048_576).toLocaleString("pt-BR", { maximumFractionDigits: 1 })} MB.`;
}

export function mensagemLimiteLinhas(): string {
  return `A planilha tem mais de ${MAX_ITENS.toLocaleString("pt-BR")} linhas de dados. Divida o arquivo e envie em chamados separados.`;
}

const CAMPOS: Array<{ nome: CabecalhoPlanilha; cabecalhos: string[]; obrigatorio?: boolean }> = [
  { nome: "matricula", cabecalhos: ["MATRÍCULA"], obrigatorio: true },
  { nome: "celula", cabecalhos: ["CELULA"] },
  { nome: "data_atividade", cabecalhos: ["DIA", "DATA", "DATA DA ATIVIDADE", "DATA INICIO ATIVIDADE", "DATA DE INICIO DA ATIVIDADE"], obrigatorio: true },
  { nome: "hora_inicio", cabecalhos: ["HORA INICIO"] },
  { nome: "hora_fim", cabecalhos: ["HORA FIM"] },
  { nome: "atividade", cabecalhos: ["ATIVIDADE"] },
  { nome: "motivo_ajuste", cabecalhos: ["MOTIVO DA PAUSA", "MOTIVO PAUSA", "MOTIVO AJUSTE", "MOTIVO DO AJUSTE"], obrigatorio: true },
];

export function normalizarNomeAtividade(valor: string): string {
  return valor
    .normalize("NFD")
    .replace(/[\u0300-\u036f]/g, "")
    .toLocaleUpperCase("pt-BR")
    .trim()
    .replace(/\s+/g, " ");
}

function normalizarCabecalho(valor: string): string {
  return normalizarNomeAtividade(valor).replace(/[^A-Z0-9]+/g, " ").trim();
}

export function lerArquivoPlanilha(
  dados: ArrayBuffer,
  atividades: AtividadeCatalogo[],
): ResultadoImportacao {
  if (dados.byteLength > MAX_BYTES) {
    return { itens: [], erros: [{ linha: 0, campo: "arquivo", erro: mensagemLimiteBytes() }] };
  }

  // sheetRows limita a leitura: cabeçalho + MAX_ITENS linhas + 1 para detectar excesso.
  const workbook = XLSX.read(dados, { type: "array", cellDates: false, sheetRows: MAX_ITENS + 2 });
  const nomeFolha = workbook.SheetNames[0];
  if (!nomeFolha) {
    return { itens: [], erros: [{ linha: 1, campo: "arquivo", erro: "A planilha não contém abas." }] };
  }

  const folha = workbook.Sheets[nomeFolha];
  // Com sheetRows o !ref é truncado; o intervalo original fica em !fullref.
  const referencia = (folha as XLSX.WorkSheet & { "!fullref"?: string })["!fullref"] ?? folha["!ref"];
  if (referencia && XLSX.utils.decode_range(referencia).e.r > MAX_ITENS) {
    return { itens: [], erros: [{ linha: 0, campo: "arquivo", erro: mensagemLimiteLinhas() }] };
  }

  return lerFolha(folha, atividades, workbook.Workbook?.WBProps?.date1904);
}

export function lerFolha(
  folha: XLSX.WorkSheet,
  atividades: AtividadeCatalogo[],
  dataBase1904 = false,
): ResultadoImportacao {
  const intervalo = XLSX.utils.decode_range(folha["!ref"] ?? "A1");
  const erros: ErroImportacao[] = [];
  const indices = new Map<CabecalhoPlanilha, number>();

  for (let coluna = intervalo.s.c; coluna <= intervalo.e.c; coluna += 1) {
    const valor = textoCelula(folha, 0, coluna);
    const normalizado = normalizarCabecalho(valor);
    const campo = CAMPOS.find((item) => item.cabecalhos.some((nome) => normalizarCabecalho(nome) === normalizado));
    if (!campo) continue;

    if (indices.has(campo.nome)) {
      erros.push({ linha: 1, campo: campo.nome, erro: `Cabeçalho duplicado: ${valor}.` });
      continue;
    }
    indices.set(campo.nome, coluna);
  }

  for (const campo of CAMPOS) {
    if (campo.obrigatorio && !indices.has(campo.nome)) {
      erros.push({ linha: 1, campo: campo.nome, erro: `Coluna obrigatória ausente: ${campo.cabecalhos[0]}.` });
    }
  }
  if (erros.length > 0) return { itens: [], erros };

  const atividadesPorNome = new Map<string, number | null>();
  for (const atividade of atividades) {
    const nome = normalizarNomeAtividade(atividade.nome);
    atividadesPorNome.set(nome, atividadesPorNome.has(nome) ? null : atividade.id);
  }
  const itens: ItemImportacao[] = [];

  for (let linha = 1; linha <= intervalo.e.r; linha += 1) {
    const linhaPlanilha = linha + 1;
    const valores = Object.fromEntries(
      Array.from(indices, ([campo, coluna]) => [
        campo,
        campo === "matricula" && valorCelula(folha, linha, coluna) !== null
          ? textoCelula(folha, linha, coluna)
          : valorCelula(folha, linha, coluna),
      ]),
    ) as Partial<Record<CabecalhoPlanilha, unknown>>;
    if (Array.from(indices.values()).every((coluna) => textoCelula(folha, linha, coluna).trim() === "")) continue;

    const errosDaLinha: ErroImportacao[] = [];
    const matricula = textoValor(valores.matricula).trim();
    if (matricula === "" || matricula.length > 64) {
      errosDaLinha.push({ linha: linhaPlanilha, campo: "matricula", erro: "Informe uma matrícula com até 64 caracteres." });
    }

    const dataAtividade = converterData(valores.data_atividade, dataBase1904);
    if (!dataAtividade) {
      errosDaLinha.push({ linha: linhaPlanilha, campo: "data_atividade", erro: "Use uma data válida, como 31/12/2026." });
    }

    const motivo = textoValor(valores.motivo_ajuste).trim();
    if (!motivo) errosDaLinha.push({ linha: linhaPlanilha, campo: "motivo_ajuste", erro: "Informe o motivo da pausa." });
    else if (motivo.length > MAX_TEXTO) {
      errosDaLinha.push({ linha: linhaPlanilha, campo: "motivo_ajuste", erro: `O motivo da pausa deve ter no máximo ${MAX_TEXTO.toLocaleString("pt-BR")} caracteres.` });
    }

    const horaInicio = converterHora(valores.hora_inicio);
    const horaFim = converterHora(valores.hora_fim);
    const temHorarios = [valores.hora_inicio, valores.hora_fim].some((valor) => valor !== undefined && valor !== "");
    if (temHorarios && !horaInicio) errosDaLinha.push({ linha: linhaPlanilha, campo: "hora_inicio", erro: "Use uma hora válida, como 08:30." });
    if (temHorarios && !horaFim) errosDaLinha.push({ linha: linhaPlanilha, campo: "hora_fim", erro: "Use uma hora válida, como 09:00." });

    const atividadeOrigem = textoValor(valores.atividade).trim();
    const atividadeId = atividadesPorNome.get(normalizarNomeAtividade(atividadeOrigem)) ?? null;
    const celula = textoValor(valores.celula).trim() || null;
    if (celula && celula.length > 255) errosDaLinha.push({ linha: linhaPlanilha, campo: "celula", erro: "Informe até 255 caracteres." });

    let duracaoMin: number | null = null;
    if (horaInicio && horaFim) {
      duracaoMin = segundos(horaFim) < segundos(horaInicio)
        ? -1
        : Math.floor((segundos(horaFim) - segundos(horaInicio)) / 60);
      if (duracaoMin < 0) {
        errosDaLinha.push({ linha: linhaPlanilha, campo: "hora_fim", erro: "A hora final não pode ser anterior à hora inicial." });
      }
    }

    if (errosDaLinha.length > 0) {
      erros.push(...errosDaLinha);
      continue;
    }

    itens.push({
      linha_planilha: linhaPlanilha,
      matricula,
      celula,
      data_atividade: dataAtividade!,
      hora_inicio: horaInicio,
      hora_fim: horaFim,
      atividade_id: atividadeId,
      atividade_origem: atividadeOrigem,
      motivo_ajuste: motivo,
      duracao_min: duracaoMin,
      menor_que_cinco: duracaoMin !== null && duracaoMin < 5,
    });
  }

  if (erros.length > 0) return { itens: [], erros };
  if (itens.length === 0) {
    return { itens: [], erros: [{ linha: 1, campo: "arquivo", erro: "Inclua pelo menos uma linha de dados." }] };
  }

  return { itens, erros: [] };
}

function valorCelula(folha: XLSX.WorkSheet, linha: number, coluna: number): unknown {
  const celula = folha[XLSX.utils.encode_cell({ r: linha, c: coluna })] as XLSX.CellObject | undefined;
  return celula?.t === "e" ? null : celula?.v ?? "";
}

function textoCelula(folha: XLSX.WorkSheet, linha: number, coluna: number): string {
  const celula = folha[XLSX.utils.encode_cell({ r: linha, c: coluna })] as XLSX.CellObject | undefined;
  if (!celula || celula.v === undefined || celula.v === null) return "";
  return XLSX.utils.format_cell(celula);
}

function textoValor(valor: unknown): string {
  if (valor instanceof Date) return valor.toLocaleDateString("pt-BR");
  if (typeof valor === "number") return String(valor);
  if (typeof valor === "string") return valor;
  return "";
}

function converterData(valor: unknown, dataBase1904: boolean): string | null {
  if (valor instanceof Date && !Number.isNaN(valor.getTime())) {
    return `${valor.getFullYear()}-${dois(valor.getMonth() + 1)}-${dois(valor.getDate())}`;
  }

  if (typeof valor === "number" && Number.isFinite(valor)) {
    const data = XLSX.SSF.parse_date_code(valor, { date1904: dataBase1904 });
    return data ? formatarDataValida(data.y, data.m, data.d) : null;
  }

  if (typeof valor !== "string") return null;
  const texto = valor.trim();
  const iso = /^(\d{4})-(\d{1,2})-(\d{1,2})$/.exec(texto);
  const brasileiro = /^(\d{1,2})\/(\d{1,2})\/(\d{2}|\d{4})$/.exec(texto);
  let ano: number;
  let mes: number;
  let dia: number;

  if (iso) {
    ano = Number(iso[1]);
    mes = Number(iso[2]);
    dia = Number(iso[3]);
  } else if (brasileiro) {
    dia = Number(brasileiro[1]);
    mes = Number(brasileiro[2]);
    ano = Number(brasileiro[3]);
    if (ano < 100) ano += ano < 70 ? 2000 : 1900;
  } else {
    return null;
  }

  return formatarDataValida(ano, mes, dia);
}

function formatarDataValida(ano: number, mes: number, dia: number): string | null {
  const data = new Date(Date.UTC(ano, mes - 1, dia));
  if (data.getUTCFullYear() !== ano || data.getUTCMonth() + 1 !== mes || data.getUTCDate() !== dia) return null;
  return `${ano}-${dois(mes)}-${dois(dia)}`;
}

function converterHora(valor: unknown): string | null {
  if (valor instanceof Date && !Number.isNaN(valor.getTime())) {
    return `${dois(valor.getHours())}:${dois(valor.getMinutes())}:${dois(valor.getSeconds())}`;
  }

  if (typeof valor === "number" && Number.isFinite(valor)) {
    const fracao = ((valor % 1) + 1) % 1;
    const totalSegundos = Math.round(fracao * 86_400) % 86_400;
    return formatarHora(totalSegundos);
  }

  if (typeof valor !== "string") return null;
  const partes = /^(\d{1,2}):([0-5]\d)(?::([0-5]\d))?$/.exec(valor.trim());
  if (!partes) return null;
  const hora = Number(partes[1]);
  if (hora > 23) return null;
  return `${dois(hora)}:${partes[2]}:${partes[3] ?? "00"}`;
}

function segundos(hora: string): number {
  const [h, m, s] = hora.split(":").map(Number);
  return h * 3600 + m * 60 + s;
}

function formatarHora(segundosTotais: number): string {
  const hora = Math.floor(segundosTotais / 3600);
  const minuto = Math.floor((segundosTotais % 3600) / 60);
  const segundo = segundosTotais % 60;
  return `${dois(hora)}:${dois(minuto)}:${dois(segundo)}`;
}

function dois(valor: number): string {
  return String(valor).padStart(2, "0");
}
