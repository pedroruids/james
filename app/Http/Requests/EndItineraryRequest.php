<?php

namespace App\Http\Requests;

use App\Models\Itinerary;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;

/**
 * Terminei a rota: `ended_at` em ISO 8601 (com fuso), ou vazio para agora, e o
 * motivo, que é opcional.
 */
class EndItineraryRequest extends FormRequest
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
            // Folga para relógios adiantados. Não ser antes da partida vê-se em FeedActions::end().
            'ended_at' => ['nullable', 'date', 'before:+5 minutes'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ended_at.date' => 'Escolhe o dia e a hora em que terminaste.',
            'ended_at.before' => 'Essa hora ainda não chegou. Termina a rota quando parares.',
            'reason.max' => 'O texto é grande de mais: até 1000 letras.',
        ];
    }

    public function endedAt(): ?Carbon
    {
        $value = $this->validated('ended_at');

        return $value === null ? null : Carbon::parse($value);
    }
}
