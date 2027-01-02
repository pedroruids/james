<?php

namespace App\Http\Controllers;

use App\Enums\ActivityType;
use App\Enums\ItineraryVisibility;
use App\Enums\TravelMode;
use App\Itineraries\DayPlan;
use App\Itineraries\Ebike;
use App\Itineraries\LegReshaper;
use App\Itineraries\StagePlanner;
use App\Itineraries\TrackSplitter;
use App\Models\Track;
use App\Tracks\TrackParseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Dividir um trilho grande em etapas, a pé ou de bicicleta, e fazer dele uma
 * rota de vários dias.
 */
class TrackSplitController extends Controller
{
    public function __construct(
        private readonly StagePlanner $planner,
        private readonly TrackSplitter $splitter,
    ) {}

    public function create(Request $request, Track $track): Response|RedirectResponse
    {
        Gate::authorize('view', $track);

        if ($track->distance_m < StagePlanner::MIN_TRACK_M) {
            Inertia::flash('toast', ['type' => 'info', 'message' => 'Este trilho é curto demais para dividir em etapas.']);

            return to_route('tracks.show', $track);
        }

        $profile = $this->splitter->profile($track);
        $lodgings = $this->planner->lodgings($track, $profile);
        $mode = TravelMode::fromParam($request->query('modo'))
            ?? $track->activity_type->travelMode()
            ?? TravelMode::Foot;
        $days = $request->integer('dias');
        $days = $days > 0
            ? $this->planner->clampDays($profile, $days)
            : $this->planner->suggestedDays($profile, $mode);
        $ends = LegReshaper::ends($track->name);
        $mine = $track->user_id === $request->user()->id;

        return Inertia::render('tracks/split', [
            'plan' => [
                'mode' => $mode->value,
                'days' => $days,
                'cuts' => $this->planner->cuts($profile, $mode, $days, $lodgings),
            ],
            // Os dados do trilho só vão na primeira visita: mudar os dias só pede `plan`.
            'track' => fn () => [
                'id' => $track->id,
                'name' => $track->name,
                'author' => $mine ? null : $track->user->name,
                'has_elevation' => $track->elevation_gain_m !== null,
                'samples' => $profile->sampled(StagePlanner::MAX_SAMPLES),
            ],
            'lodgings' => fn () => $lodgings,
            'maxDays' => fn () => $this->planner->maxDays($profile),
            'minStageM' => StagePlanner::MIN_STAGE_M,
            'lastEbike' => fn () => Ebike::lastOf($request->user()),
            'activityTypes' => fn () => array_map(fn (ActivityType $type) => [
                'value' => $type->value,
                'label' => $type->label(),
                'mode' => $type->travelMode()?->value,
            ], ActivityType::cases()),
            'defaults' => fn () => [
                'activity_type' => $track->activity_type->value,
                'visibility' => $mine ? $track->visibility->value : ItineraryVisibility::Private->value,
                'name' => Str::limit($track->name, 200, ''),
                'start_name' => Str::limit($ends[0] ?? 'Início', StagePlanner::MAX_NAME, ''),
                'end_name' => Str::limit($ends[1] ?? 'Fim', StagePlanner::MAX_NAME, ''),
            ],
        ]);
    }

    public function store(Request $request, Track $track, DayPlan $plan): RedirectResponse
    {
        Gate::authorize('view', $track);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'activity_type' => ['required', Rule::enum(ActivityType::class)],
            'visibility' => ['required', Rule::enum(ItineraryVisibility::class)],
            'starts_on' => ['nullable', 'date_format:Y-m-d'],
            'start_name' => ['required', 'string', 'max:'.StagePlanner::MAX_NAME],
            'end_name' => ['required', 'string', 'max:'.StagePlanner::MAX_NAME],
            'cuts' => ['required', 'array', 'min:1', 'max:'.(StagePlanner::MAX_DAYS - 1)],
            'cuts.*.distance_m' => ['required', 'numeric', 'min:0'],
            'cuts.*.name' => ['required', 'string', 'max:'.StagePlanner::MAX_NAME],
            // Onde se escolheu dormir: entra no plano dos dias.
            'cuts.*.poi_id' => ['nullable', 'integer'],
            ...Ebike::rules(),
        ], attributes: [
            ...Ebike::attributes(),
            'name' => 'nome',
            'activity_type' => 'atividade',
            'visibility' => 'visibilidade',
            'starts_on' => 'data de início',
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
            $itinerary = $this->splitter->split($request->user(), $track, [
                'name' => $data['name'],
                'description' => $track->description,
                'activity_type' => $data['activity_type'],
                'visibility' => $data['visibility'],
                'starts_on' => $data['starts_on'] ?? null,
            ], $cuts, $data['start_name'], $data['end_name']);
        } catch (TrackParseException $e) {
            throw ValidationException::withMessages(['cuts' => $e->getMessage()]);
        }

        Ebike::save($itinerary, $data['ebike'] ?? null);
        $plan->sleepAtEnds(
            $itinerary,
            array_map(fn (array $cut) => isset($cut['poi_id']) ? (int) $cut['poi_id'] : null, array_values($data['cuts'])),
            $request->user(),
        );

        return to_route('itineraries.edit', $itinerary);
    }
}
