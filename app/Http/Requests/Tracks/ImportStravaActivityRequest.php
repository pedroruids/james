<?php

namespace App\Http\Requests\Tracks;

use Illuminate\Foundation\Http\FormRequest;

class ImportStravaActivityRequest extends FormRequest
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
            'file' => ['required', 'file', 'max:'.config('james.max_upload_kb')],
            'activity_id' => ['required', 'string', 'regex:/^\d{1,20}$/'],
            'name' => ['nullable', 'string', 'max:250'],
            'description' => ['nullable', 'string', 'max:5000'],
            'sport' => ['nullable', 'string', 'max:100'],
        ];
    }
}
