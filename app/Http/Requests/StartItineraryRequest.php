<?php

namespace App\Http\Requests;

use App\Models\Itinerary;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;

/**
 * Comecei a rota: `started_at` em ISO 8601 (com fuso), ou vazio para agora.
 */
class StartItineraryRequest extends FormRequest
{
    public function authorize(): bool
    {
        $itinerary = $this->route('itinerary');

        return $itinerary instanceof Itinerary && $this->user()->can('start', $itinerary);
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            // Folga para relógios adiantados.
            'started_at' => ['nullable', 'date', 'after:2000-01-01', 'before:+5 minutes'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'started_at.date' => 'Escolhe o dia e a hora em que começaste.',
            'started_at.after' => 'Confirma o ano em que começaste.',
            'started_at.before' => 'Essa hora ainda não chegou. Marca o início quando partires.',
        ];
    }

    public function startedAt(): ?Carbon
    {
        $value = $this->validated('started_at');

        return $value === null ? null : Carbon::parse($value);
    }
}
