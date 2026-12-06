<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Application\DTO\AlterarStatusInput;
use App\Infrastructure\Persistence\Eloquent\ItemChamadoModel;
use Illuminate\Foundation\Http\FormRequest;

final class AlterarStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('alterarStatus', ItemChamadoModel::class) ?? false;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'realizado' => ['required', 'boolean'],
            'motivo_recusa_id' => ['required_if:realizado,false', 'nullable', 'integer', 'exists:motivos_recusa,id'],
            'observacao' => ['nullable', 'string', 'max:2000'],
            'versao' => ['required', 'integer', 'min:1'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'motivo_recusa_id.required_if' => 'Informe o motivo da recusa.',
        ];
    }

    /** O autor vem sempre da sessão; qualquer autor_id do corpo é ignorado. */
    public function paraInput(int $itemId, int $autorId): AlterarStatusInput
    {
        return new AlterarStatusInput(
            $itemId,
            $this->boolean('realizado'),
            $this->filled('motivo_recusa_id') ? $this->integer('motivo_recusa_id') : null,
            $this->filled('observacao') ? $this->string('observacao')->toString() : null,
            $this->integer('versao'),
            $autorId,
        );
    }
}
