<?php

namespace App\Http\Requests\Tracks;

use App\Enums\ActivityType;
use App\Enums\Visibility;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTrackRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // O formato é validado pelo conteúdo no importador; aqui só o tamanho.
            'file' => ['required', 'file', 'max:'.config('james.max_upload_kb')],
            'name' => ['nullable', 'string', 'max:250'],
            'description' => ['nullable', 'string', 'max:5000'],
            'activity_type' => ['required', Rule::enum(ActivityType::class)],
            'visibility' => ['required', Rule::enum(Visibility::class)],
            // Depois de carregar, segue para a página que divide o trilho em etapas.
            'split' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'file' => 'ficheiro',
            'name' => 'nome',
            'activity_type' => 'atividade',
            'visibility' => 'visibilidade',
        ];
    }
}
