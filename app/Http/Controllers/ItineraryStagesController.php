<?php

namespace App\Http\Controllers;

use App\Enums\TravelMode;
use App\Itineraries\DayPlan;
use App\Itineraries\Ebike;
use App\Itineraries\StageAdjuster;
use App\Itineraries\StagePlanner;
use App\Models\Itinerary;
use App\Tracks\TrackParseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Ajustar as etapas de uma rota: mudar onde acaba cada dia, à mão ou a partir
 * dos sítios onde se vai dormir.
 */
class ItineraryStagesController extends Controller
{
    public function __construct(
        private readonly StageAdjuster $adjuster,
        private readonly StagePlanner $planner,
    ) {}

    public function edit(Request $request, Itinerary $itinerary): Response|RedirectResponse
    {
        Gate::authorize('update', $itinerary);

        if (! $itinerary->stages()->exists()) {
            Inertia::flash('toast', ['type' => 'info', 'message' => 'Junta primeiro um trilho à rota.']);

            return to_route('itineraries.edit', $itinerary);
        }

        $line = $this->adjuster->line($itinerary);
        $profile = $line->profile;
        $lodgings = $this->planner->routeLodgings($line);
        $current = $this->adjuster->current($line);
        $ebike = Ebike::of($itinerary);
        $mode = $itinerary->activity_type->travelMode() ?? ($ebike === null ? TravelMode::Foot : TravelMode::Bike);
        $days = $request->integer('dias');
        // Com um salto a meio da rota não dá para a repartir toda de novo.
        $canReplan = $line->fixedEnds() === [] && $profile->distanceM() >= StagePlanner::MIN_TRACK_M;

        if ($days > 0 && $canReplan) {
            $days = $this->planner->clampDays($profile, $days);
            $plan = ['mode' => $mode->value, 'days' => $days, 'cuts' => $this->planner->cuts($profile, $mode, $days, $lodgings)];
        } else {
            $plan = ['mode' => $mode->value, 'days' => count($line->pieces), 'cuts' => $current['cuts']];
        }

        return Inertia::render('itineraries/stages', [
            'plan' => $plan,
            'itinerary' => fn () => [
                'slug' => $itinerary->slug,
                'name' => $itinerary->name,
                'version' => $line->version(),
                'start_name' => $current['start'],
                'end_name' => $current['end'],
            ],
            'line' => fn () => [
                'has_elevation' => ! in_array(null, array_map(fn (array $p) => $p['track']->elevation_gain_m, $line->pieces), true),
                'samples' => $profile->sampled(StagePlanner::MAX_SAMPLES),
            ],
            'lodgings' => fn () => $lodgings,
            'maxDays' => fn () => max(count($line->pieces), $this->planner->maxDays($profile)),
            'canReplan' => $canReplan,
            'minStageM' => StagePlanner::MIN_STAGE_M,
            'ebike' => $ebike,
            'lastEbike' => fn () => Ebike::lastOf($request->user()),
        ]);
    }

    public function update(Request $request, Itinerary $itinerary, DayPlan $plan): RedirectResponse
    {
        Gate::authorize('update', $itinerary);

        $data = $request->validate([
            'version' => ['required', 'string'],
            'start_name' => ['required', 'string', 'max:'.StagePlanner::MAX_NAME],
            'end_name' => ['required', 'string', 'max:'.StagePlanner::MAX_NAME],
            'cuts' => ['present', 'array', 'max:'.(StagePlanner::MAX_DAYS - 1)],
            'cuts.*.distance_m' => ['required', 'numeric', 'min:0'],
            'cuts.*.name' => ['required', 'string', 'max:'.StagePlanner::MAX_NAME],
            // Onde se escolheu dormir: entra no plano dos dias.
            'cuts.*.poi_id' => ['nullable', 'integer'],
            ...Ebike::rules(),
        ], attributes: [
            ...Ebike::attributes(),
            'start_name' => 'início',
            'end_name' => 'fim',
            'cuts' => 'etapas',
            'cuts.*.name' => 'fim da etapa',
        ]);

        $cuts = array_map(
            fn (array $cut) => ['distance_m' => (float) $cut['distance_m'], 'name' => (string) $cut['name']],
            array_values($data['cuts']),
        );

        try {
            $this->adjuster->adjust($request->user(), $itinerary, $data['version'], $cuts, $data['start_name'], $data['end_name']);
        } catch (TrackParseException $e) {
            throw ValidationException::withMessages(['cuts' => $e->getMessage()]);
        }

        if (array_key_exists('ebike', $data)) {
            Ebike::save($itinerary, $data['ebike']);
        }
        $plan->sleepAtEnds(
            $itinerary,
            array_map(fn (array $cut) => isset($cut['poi_id']) ? (int) $cut['poi_id'] : null, array_values($data['cuts'])),
            $request->user(),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Etapas ajustadas.']);

        return to_route('itineraries.edit', $itinerary);
    }
}
