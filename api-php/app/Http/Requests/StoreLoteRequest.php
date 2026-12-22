<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Application\DTO\ItemInput;
use App\Application\DTO\RegistrarLoteInput;
use App\Domain\Lote\CodigoChamado;
use App\Infrastructure\Persistence\Eloquent\LoteChamadoModel;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

final class StoreLoteRequest extends FormRequest
{
    private const REGEX_HORA = '/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/';

    public function authorize(): bool
    {
        return $this->user()?->can('create', LoteChamadoModel::class) ?? false;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'codigo_id_chamado' => ['bail', 'required', 'string', 'regex:'.CodigoChamado::FORMATO_TKT],
            'supervisor_id' => ['required_without:supervisor_nome', 'prohibits:supervisor_nome', 'nullable', 'integer', 'exists:supervisores,id'],
            'supervisor_nome' => ['required_without:supervisor_id', 'nullable', 'string', 'max:255', 'regex:/[\p{L}\p{N}]/u'],
            'nome_planilha' => ['nullable', 'string', 'max:255'],
            'itens' => ['required', 'array', 'min:1', 'max:'.$this->limite('max_itens')],
            'itens.*.linha_planilha' => ['required', 'integer', 'min:1', 'max:2147483647'],
            'itens.*.matricula' => ['required', 'string', 'max:64'],
            'itens.*.celula' => ['nullable', 'string', 'max:255'],
            'itens.*.data_atividade' => ['required', 'date_format:Y-m-d'],
            'itens.*.hora_inicio' => ['required_with:itens.*.hora_fim', 'nullable', 'string', 'regex:'.self::REGEX_HORA],
            'itens.*.hora_fim' => ['required_with:itens.*.hora_inicio', 'nullable', 'string', 'regex:'.self::REGEX_HORA],
            'itens.*.atividade_id' => ['nullable', 'integer', 'exists:catalogo_atividades,id'],
            'itens.*.motivo_ajuste' => ['required', 'string', 'max:'.$this->limite('max_texto')],
        ];
    }

    private function limite(string $chave): int
    {
        return (int) config('importacao.'.$chave);
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'codigo_id_chamado.required' => 'Informe o TKT do chamado.',
            'codigo_id_chamado.regex' => 'Informe tkt- seguido de 9 números. Exemplo tkt-123456789.',
            'supervisor_nome.required_without' => 'Informe o nome do supervisor.',
            'supervisor_nome.regex' => 'Informe um nome de supervisor válido.',
            'itens.max' => 'A planilha tem linhas demais: o limite é de '.$this->limite('max_itens').' linhas por chamado. Divida o arquivo e envie em chamados separados.',
            'itens.*.matricula.required' => 'Informe a matrícula.',
            'itens.*.matricula.max' => 'A matrícula deve ter no máximo 64 caracteres.',
            'itens.*.motivo_ajuste.max' => 'O motivo da pausa deve ter no máximo '.$this->limite('max_texto').' caracteres.',
            'itens.*.linha_planilha.required' => 'Informe a linha da planilha.',
            'itens.*.linha_planilha.max' => 'O número da linha deve ser menor ou igual a 2147483647.',
            'itens.*.data_atividade.required' => 'Data da atividade obrigatória.',
            'itens.*.data_atividade.date_format' => 'Data da atividade deve estar no formato AAAA-MM-DD.',
            'itens.*.hora_inicio.required_with' => 'Informe a hora de início para completar o intervalo.',
            'itens.*.hora_inicio.regex' => 'Hora de início inválida (use HH:MM).',
            'itens.*.hora_fim.required_with' => 'Informe a hora de fim para completar o intervalo.',
            'itens.*.hora_fim.regex' => 'Hora de fim inválida (use HH:MM).',
            'itens.*.atividade_id.exists' => 'Atividade inexistente no catálogo.',
            'itens.*.motivo_ajuste.required' => 'Informe o motivo da pausa.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v): void {
            $itens = $this->input('itens');
            if (! is_array($itens)) {
                return;
            }
            foreach ($itens as $i => $item) {
                if (! is_array($item) || $v->errors()->has("itens.$i.hora_inicio") || $v->errors()->has("itens.$i.hora_fim")) {
                    continue;
                }
                $inicio = $item['hora_inicio'] ?? null;
                $fim = $item['hora_fim'] ?? null;
                if (is_string($inicio) && is_string($fim) && str_pad($fim, 8, ':00') < str_pad($inicio, 8, ':00')) {
                    $v->errors()->add("itens.$i.hora_fim", 'A hora de fim não pode ser anterior à hora de início.');
                }
            }
        });
    }

    public function paraInput(): RegistrarLoteInput
    {
        /** @var array{codigo_id_chamado: string, supervisor_id?: int|string|null, supervisor_nome?: string, nome_planilha?: ?string, itens: list<array<string, mixed>>} $dados */
        $dados = $this->validated();

        $itens = array_map(static fn (array $i): ItemInput => new ItemInput(
            (int) $i['linha_planilha'],
            (string) $i['matricula'],
            isset($i['celula']) ? (string) $i['celula'] : null,
            (string) $i['data_atividade'],
            isset($i['hora_inicio']) ? (string) $i['hora_inicio'] : null,
            isset($i['hora_fim']) ? (string) $i['hora_fim'] : null,
            isset($i['atividade_id']) ? (int) $i['atividade_id'] : null,
            (string) $i['motivo_ajuste'],
        ), $dados['itens']);

        return new RegistrarLoteInput(
            strtolower($dados['codigo_id_chamado']),
            isset($dados['supervisor_id']) ? (int) $dados['supervisor_id'] : (string) ($dados['supervisor_nome'] ?? ''),
            $itens,
            $dados['nome_planilha'] ?? null,
        );
    }

    /**
     * Quando há linha inválida responde com a lista por linha da planilha (nada é gravado).
     */
    protected function failedValidation(Validator $validator): never
    {
        $erros = [];
        $rejeitadas = [];

        foreach ($validator->errors()->messages() as $chave => $mensagens) {
            if (preg_match('/^itens\.(\d+)\.(\w+)$/', $chave, $m) !== 1) {
                continue;
            }
            $indice = (int) $m[1];
            $linha = $this->input("itens.$indice.linha_planilha");
            $rejeitadas[$indice] = true;
            foreach ($mensagens as $mensagem) {
                $erros[] = [
                    'linha' => is_numeric($linha) ? (int) $linha : $indice + 1,
                    'campo' => $m[2],
                    'erro' => $mensagem,
                ];
            }
        }

        $mensagem = $erros === [] ? 'Dados do chamado inválidos.' : 'Planilha inválida. Corrija as linhas indicadas.';
        $erroDeItens = $validator->errors()->first('itens');
        if ($erros === [] && $erroDeItens !== '') {
            $mensagem = $erroDeItens;
        }

        throw new HttpResponseException(response()->json([
            'message' => $mensagem,
            'erros' => $erros,
            'total_rejeitado' => count($rejeitadas),
            'errors' => $validator->errors()->messages(),
        ], 422));
    }
}
