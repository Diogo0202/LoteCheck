<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Application\DTO\ItemInput;
use App\Application\DTO\RegistrarLoteInput;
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

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'codigo_id_chamado' => ['required', 'string', 'max:60'],
            'supervisor_id' => ['required', 'integer', 'exists:supervisores,id'],
            'itens' => ['required', 'array', 'min:1'],
            'itens.*.linha_planilha' => ['required', 'integer', 'min:1'],
            'itens.*.matricula' => ['required', 'string', 'max:255'],
            'itens.*.celula' => ['nullable', 'string', 'max:255'],
            'itens.*.data_atividade' => ['required', 'date_format:Y-m-d'],
            'itens.*.hora_inicio' => ['required', 'string', 'regex:'.self::REGEX_HORA],
            'itens.*.hora_fim' => ['required', 'string', 'regex:'.self::REGEX_HORA],
            'itens.*.atividade_id' => ['required', 'integer', 'exists:catalogo_atividades,id'],
            'itens.*.motivo_ajuste' => ['nullable', 'string'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'itens.*.matricula.required' => 'Matrícula obrigatória: linhas sem matrícula não são importadas.',
            'itens.*.linha_planilha.required' => 'Informe a linha da planilha.',
            'itens.*.data_atividade.required' => 'Data da atividade obrigatória.',
            'itens.*.data_atividade.date_format' => 'Data da atividade deve estar no formato AAAA-MM-DD.',
            'itens.*.hora_inicio.required' => 'Hora de início obrigatória.',
            'itens.*.hora_inicio.regex' => 'Hora de início inválida (use HH:MM).',
            'itens.*.hora_fim.required' => 'Hora de fim obrigatória.',
            'itens.*.hora_fim.regex' => 'Hora de fim inválida (use HH:MM).',
            'itens.*.atividade_id.required' => 'Atividade obrigatória.',
            'itens.*.atividade_id.exists' => 'Atividade inexistente no catálogo.',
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
                if (is_string($inicio) && is_string($fim) && substr($fim, 0, 5) < substr($inicio, 0, 5)) {
                    $v->errors()->add("itens.$i.hora_fim", 'A hora de fim não pode ser anterior à hora de início.');
                }
            }
        });
    }

    public function paraInput(): RegistrarLoteInput
    {
        /** @var array{codigo_id_chamado: string, supervisor_id: int|string, itens: list<array<string, mixed>>} $dados */
        $dados = $this->validated();

        $itens = array_map(static fn (array $i): ItemInput => new ItemInput(
            (int) $i['linha_planilha'],
            (string) $i['matricula'],
            isset($i['celula']) ? (string) $i['celula'] : null,
            (string) $i['data_atividade'],
            (string) $i['hora_inicio'],
            (string) $i['hora_fim'],
            (int) $i['atividade_id'],
            isset($i['motivo_ajuste']) ? (string) $i['motivo_ajuste'] : null,
        ), $dados['itens']);

        return new RegistrarLoteInput($dados['codigo_id_chamado'], (int) $dados['supervisor_id'], $itens);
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

        throw new HttpResponseException(response()->json([
            'message' => $erros === [] ? 'Dados do lote inválidos.' : 'O lote contém linhas inválidas; nada foi gravado.',
            'erros' => $erros,
            'total_rejeitado' => count($rejeitadas),
            'errors' => $validator->errors()->messages(),
        ], 422));
    }
}
