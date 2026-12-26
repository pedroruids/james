<?php

namespace App\Http\Controllers;

use App\Itineraries\RouteExtender;
use App\Models\Itinerary;
use App\Tracks\TrackParseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Adicionar etapas a uma rota: continuar (ou começar antes) por um Caminho.
 */
class ItineraryExtensionController extends Controller
{
    public function __construct(private readonly RouteExtender $extender) {}

    public function index(Itinerary $itinerary): JsonResponse
    {
        Gate::authorize('update', $itinerary);

        $list = fn (string $side) => array_map(
            fn (array $option) => Arr::only($option, ['key', 'name', 'caminho', 'distance_m', 'stages']),
            $this->extender->options($itinerary, $side),
        );

        return response()->json([
            RouteExtender::AFTER => $list(RouteExtender::AFTER),
            RouteExtender::BEFORE => $list(RouteExtender::BEFORE),
        ]);
    }

    /** O traçado de uma opção, para a ver no mapa antes de a juntar. */
    public function preview(Request $request, Itinerary $itinerary): JsonResponse
    {
        Gate::authorize('update', $itinerary);

        $data = $request->validate([
            'side' => ['required', Rule::in([RouteExtender::AFTER, RouteExtender::BEFORE])],
            'key' => ['required', 'string', 'max:100'],
        ]);
        $option = collect($this->extender->options($itinerary, $data['side']))->firstWhere('key', $data['key']) ?? abort(404);

        return response()->json(['coordinates' => $this->extender->outline($option)]);
    }

    public function store(Request $request, Itinerary $itinerary): RedirectResponse
    {
        Gate::authorize('update', $itinerary);

        $data = $request->validate([
            'side' => ['required', Rule::in([RouteExtender::AFTER, RouteExtender::BEFORE])],
            'key' => ['required', 'string', 'max:100'],
        ], attributes: ['side' => 'lado', 'key' => 'destino']);

        try {
            $added = $this->extender->extend($request->user(), $itinerary, $data['side'], $data['key']);
        } catch (TrackParseException $e) {
            throw ValidationException::withMessages(['key' => $e->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $data['side'] === RouteExtender::AFTER
            ? "A rota vai agora até {$added['name']}."
            : "A rota começa agora em {$added['name']}."]);

        return back();
    }
}
