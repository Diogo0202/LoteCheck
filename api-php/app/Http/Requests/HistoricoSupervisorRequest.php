<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class HistoricoSupervisorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return ['dias' => ['sometimes', 'integer', 'between:1,365']];
    }

    public function dias(): int
    {
        return (int) $this->validated('dias', 90);
    }
}
