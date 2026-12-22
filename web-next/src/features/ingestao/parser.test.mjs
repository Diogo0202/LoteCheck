import assert from "node:assert/strict";
import { describe, it } from "node:test";
import * as XLSX from "xlsx";

process.env.NEXT_PUBLIC_IMPORTACAO_MAX_ITENS = "3";
process.env.NEXT_PUBLIC_IMPORTACAO_MAX_TEXTO = "20";
const { lerFolha, lerArquivoPlanilha } = await import("./parser.ts");

function arquivoXlsx(linhas) {
  const livro = XLSX.utils.book_new();
  XLSX.utils.book_append_sheet(livro, XLSX.utils.aoa_to_sheet(linhas), "Folha1");
  const bytes = XLSX.write(livro, { type: "array", bookType: "xlsx" });
  return bytes instanceof ArrayBuffer ? bytes : new Uint8Array(bytes).buffer;
}

const atividades = [{ id: 7, nome: "Orientação" }];

describe("parser de planilhas", () => {
  it("preserva a data e a hora das células formatadas do Excel", () => {
    const livro = XLSX.utils.book_new();
    const folha = XLSX.utils.aoa_to_sheet([
      ["MATRÍCULA", "DATA INICIO ATIVIDADE", "HORA INICIO", "HORA FIM", "MOTIVO AJUSTE"],
      ["00123", 45000, 8 / 24, 9 / 24, "Orientação"],
    ]);
    folha.B2.z = "dd/mm/yyyy";
    folha.C2.z = "hh:mm";
    folha.D2.z = "hh:mm";
    XLSX.utils.book_append_sheet(livro, folha, "Folha1");

    const fusoOriginal = process.env.TZ;
    try {
      for (const fuso of ["UTC", "America/Sao_Paulo"]) {
        process.env.TZ = fuso;
        for (const [date1904, data] of [[false, "2023-03-15"], [true, "2027-03-16"]]) {
          livro.Workbook = { WBProps: { date1904 } };
          const resultado = lerArquivoPlanilha(XLSX.write(livro, { type: "array", bookType: "xlsx" }), []);
          assert.deepEqual(resultado.erros, []);
          assert.equal(resultado.itens[0].data_atividade, data);
          assert.equal(resultado.itens[0].hora_inicio, "08:00:00");
          assert.equal(resultado.itens[0].hora_fim, "09:00:00");
        }
      }
    } finally {
      if (fusoOriginal === undefined) delete process.env.TZ;
      else process.env.TZ = fusoOriginal;
    }
  });

  it("separa nomes de atividade que diferem pela pontuação", () => {
    const folha = XLSX.utils.aoa_to_sheet([
      ["MATRÍCULA", "DATA", "MOTIVO AJUSTE", "ATIVIDADE"],
      ["00123", "15/03/2023", "Orientação", "ATRASO/BH"],
      ["00456", "15/03/2023", "Orientação", "ATRASO BH"],
    ]);
    const resultado = lerFolha(folha, [{ id: 10, nome: "ATRASO/BH" }, { id: 20, nome: "ATRASO BH" }]);
    assert.deepEqual(resultado.erros, []);
    assert.deepEqual(resultado.itens.map(item => item.atividade_id), [10, 20]);
  });

  it("normaliza cabeçalhos fora de ordem e preserva zeros pelo formato Excel", () => {
    const folha = XLSX.utils.aoa_to_sheet([
      ["Motivo Ajuste", "ATIVIDADE", "HORA FIM", "Célula", "Matrícula", "Data Inicio Atividade", "Hora Inicio"],
      ["Revisão", "orientacao", "12:04", "Suporte", 123, "31/12/2026", 0.5],
    ]);
    folha.E2 = { t: "n", v: 123, z: "00000" };

    const resultado = lerFolha(folha, atividades);

    assert.deepEqual(resultado.erros, []);
    assert.equal(resultado.itens[0]?.matricula, "00123");
    assert.equal(resultado.itens[0]?.atividade_id, 7);
    assert.equal(resultado.itens[0]?.data_atividade, "2026-12-31");
    assert.equal(resultado.itens[0]?.hora_inicio, "12:00:00");
    assert.equal(resultado.itens[0]?.duracao_min, 4);
    assert.equal(resultado.itens[0]?.menor_que_cinco, true);
  });

  it("rejeita a planilha inteira quando uma linha tem matrícula ou motivo vazio", () => {
    const folha = XLSX.utils.aoa_to_sheet([
      ["MATRÍCULA", "CÉLULA", "DATA INICIO ATIVIDADE", "HORA INICIO", "HORA FIM", "ATIVIDADE", "MOTIVO AJUSTE"],
      ["00042", "CX", 46387, 0.375, 0.5, "Atividade nova", "Texto"],
      ["", "CX", "31/12/2026", "09:00", "09:10", "Orientação", ""],
    ]);

    const resultado = lerFolha(folha, atividades);

    assert.equal(resultado.itens.length, 0);
    assert.deepEqual(resultado.erros.map(({ linha, campo }) => [linha, campo]), [[3, "matricula"], [3, "motivo_ajuste"]]);
  });

  it("informa cabeçalhos obrigatórios ausentes na linha 1", () => {
    const folha = XLSX.utils.aoa_to_sheet([["MATRÍCULA", "ATIVIDADE"]]);
    const resultado = lerFolha(folha, atividades);

    assert.equal(resultado.itens.length, 0);
    assert.equal(resultado.erros.length, 2);
    assert.ok(resultado.erros.every((erro) => erro.linha === 1));
    assert.ok(resultado.erros.some((erro) => erro.campo === "data_atividade"));
  });

  it("aceita as colunas obrigatórias sem horários nem atividade e preserva matrículas repetidas na auditoria", () => {
    const folha = XLSX.utils.aoa_to_sheet([
      ["Motivo da Pausa", "DIA", "Matrícula"],
      ["Ajuste da pausa", 46387, "00042"],
      ["Pausa remarcada", "31/12/2026", "00042"],
    ]);
    const resultado = lerFolha(folha, atividades);

    assert.deepEqual(resultado.erros, []);
    assert.equal(resultado.itens.length, 2);
    assert.equal(resultado.itens[0].data_atividade, "2026-12-31");
    assert.equal(resultado.itens[0].matricula, "00042");
    assert.equal(resultado.itens[0].motivo_ajuste, "Ajuste da pausa");
    assert.equal(resultado.itens[0].hora_inicio, null);
    assert.equal(resultado.itens[0].atividade_id, null);
  });

  it("rejeita data impossível e planilha sem linhas", () => {
    const colunas = ["Matrícula", "Dia", "Motivo da pausa"];
    const dataInvalida = lerFolha(XLSX.utils.aoa_to_sheet([colunas, ["12", "30/02/2026", "Pausa"]]), atividades);
    const vazia = lerFolha(XLSX.utils.aoa_to_sheet([colunas]), atividades);

    assert.equal(dataInvalida.erros[0].campo, "data_atividade");
    assert.equal(vazia.erros[0].campo, "arquivo");
  });

  it("rejeita planilha com mais linhas de dados que o limite, sem truncar em silêncio", () => {
    const colunas = ["Matrícula", "Dia", "Motivo da pausa"];
    const dados = (total) => Array.from({ length: total }, (_, i) => [String(i + 1), "31/12/2026", "Pausa"]);

    const noLimite = lerArquivoPlanilha(arquivoXlsx([colunas, ...dados(3)]), atividades);
    assert.deepEqual(noLimite.erros, []);
    assert.equal(noLimite.itens.length, 3);

    const acima = lerArquivoPlanilha(arquivoXlsx([colunas, ...dados(4)]), atividades);
    assert.equal(acima.itens.length, 0);
    assert.equal(acima.erros[0].campo, "arquivo");
    assert.match(acima.erros[0].erro, /mais de 3 linhas/);
  });

  it("transforma motivo acima do limite em erro de linha", () => {
    const colunas = ["Matrícula", "Dia", "Motivo da pausa"];
    const resultado = lerFolha(
      XLSX.utils.aoa_to_sheet([colunas, ["1", "31/12/2026", "x".repeat(21)], ["2", "31/12/2026", "x".repeat(20)]]),
      atividades,
    );

    assert.equal(resultado.itens.length, 0);
    assert.deepEqual(resultado.erros.map(({ linha, campo }) => [linha, campo]), [[2, "motivo_ajuste"]]);
  });
});
