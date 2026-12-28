<?php

namespace App\Http\Requests;

use App\Models\Itinerary;
use App\Models\ItineraryEntry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Publicar no feed de uma rota: nota, foto ou sítio, no site e na app.
 */
class StoreEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('post', $this->itinerary());
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in([ItineraryEntry::TYPE_NOTE, ItineraryEntry::TYPE_POI, ItineraryEntry::TYPE_PHOTO])],
            'title' => ['required', 'string', 'max:200'],
            'body' => ['nullable', 'string', 'max:5000'],
            'itinerary_track_id' => [
                'nullable', 'integer',
                Rule::exists('itinerary_tracks', 'id')->where('itinerary_id', $this->itinerary()->id),
            ],
            'lat' => ['nullable', 'required_with:lon', 'required_if:type,poi', 'numeric', 'between:-90,90'],
            'lon' => ['nullable', 'required_with:lat', 'required_if:type,poi', 'numeric', 'between:-180,180'],
            'poi_category_id' => ['nullable', 'required_if:type,poi', 'exists:poi_categories,id'],
            'photo' => ['nullable', 'required_if:type,photo', 'image', 'max:10240'],
            // A app reenvia o que ficou por enviar: a mesma referência não duplica.
            'client_ref' => ['nullable', 'uuid'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'lat.required_if' => 'Marca o sítio no mapa.',
            'lon.required_if' => 'Marca o sítio no mapa.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'title' => 'título',
            'poi_category_id' => 'categoria',
            'photo' => 'foto',
        ];
    }

    private function itinerary(): Itinerary
    {
        $itinerary = $this->route('itinerary');

        return $itinerary instanceof Itinerary ? $itinerary : abort(404);
    }
}
