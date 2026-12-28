<?php

namespace App\Http\Controllers\Api;

use App\Enums\StopKind;
use App\Http\Controllers\Controller;
use App\Itineraries\DayPlan;
use App\Models\Itinerary;
use App\Models\ItineraryStop;
use App\Models\ItineraryTrack;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * "Dormir e comer" na app: escolher sítios perto de cada dia. Cada mudança
 * devolve todas as paragens da rota.
 */
class PlanController extends Controller
{
    public function __construct(private readonly DayPlan $plan) {}

    /**
     * GET /api/itineraries/{slug}/legs/{id}/nearby: sítios perto da etapa, pela ordem de passagem.
     */
    public function nearby(Request $request, Itinerary $itinerary, ItineraryTrack $leg): JsonResponse
    {
        Gate::authorize('viewPlan', $itinerary);

        return response()->json(['data' => $this->plan->nearby($itinerary, $leg, $request->user())]);
    }

    /**
     * POST /api/itineraries/{slug}/stops
     */
    public function store(Request $request, Itinerary $itinerary): JsonResponse
    {
        Gate::authorize('update', $itinerary);

        $this->plan->add($request->user(), $itinerary, $request->validate([
            'leg_id' => ['present', 'nullable', 'integer'],
            'kind' => ['required', Rule::enum(StopKind::class)],
            'poi_id' => ['nullable', 'integer'],
            'name' => ['required_without:poi_id', 'nullable', 'string', 'max:200'],
            'lat' => ['nullable', 'required_with:lon', 'numeric', 'between:-90,90'],
            'lon' => ['nullable', 'required_with:lat', 'numeric', 'between:-180,180'],
        ], attributes: ['name' => 'nome']));

        return $this->stops($itinerary);
    }

    /**
     * PATCH /api/itineraries/{slug}/stops/{id}: por reservar (`todo`), reservado (`done`) ou não precisa (null).
     */
    public function update(Request $request, Itinerary $itinerary, ItineraryStop $stop): JsonResponse
    {
        Gate::authorize('update', $itinerary);

        $stop->update($request->validate([
            'booking' => ['present', 'nullable', Rule::in([ItineraryStop::BOOKING_TODO, ItineraryStop::BOOKING_DONE])],
        ]));

        return $this->stops($itinerary);
    }

    /**
     * DELETE /api/itineraries/{slug}/stops/{id}
     */
    public function destroy(Itinerary $itinerary, ItineraryStop $stop): JsonResponse
    {
        Gate::authorize('update', $itinerary);

        $stop->delete();

        return $this->stops($itinerary);
    }

    private function stops(Itinerary $itinerary): JsonResponse
    {
        return response()->json(['data' => $this->plan->stops($itinerary)]);
    }
}
