<?php

namespace App\Http\Controllers;

use App\Enums\StopKind;
use App\Itineraries\BookingReminders;
use App\Itineraries\DayPlan;
use App\Itineraries\ItineraryPresenter;
use App\Itineraries\PlanCalendar;
use App\Itineraries\StopPlacer;
use App\Models\Itinerary;
use App\Models\ItineraryStop;
use App\Models\ItineraryTrack;
use App\Models\Poi;
use App\Tracks\TrackParseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Plano dos dias de uma rota: onde dormir, comer e o que visitar.
 */
class ItineraryPlanController extends Controller
{
    public function __construct(
        private readonly DayPlan $plan,
        private readonly ItineraryPresenter $presenter,
    ) {}

    public function show(Request $request, Itinerary $itinerary): Response|RedirectResponse
    {
        Gate::authorize('viewPlan', $itinerary);

        $stages = $itinerary->stages()->get();
        if ($stages->isEmpty()) {
            Inertia::flash('toast', ['type' => 'info', 'message' => 'Junta primeiro um track à rota.']);

            return to_route($request->user()->can('update', $itinerary) ? 'itineraries.edit' : 'itineraries.show', $itinerary);
        }

        /** @var ItineraryTrack $leg */
        $leg = $stages->firstWhere('day', $request->integer('dia')) ?? $stages->first();

        return Inertia::render('itineraries/plan', [
            // As geometrias só vão na primeira visita: mudar de dia pede `day` e `nearby`.
            'itinerary' => fn () => [
                ...$this->presenter->summary($itinerary),
                'legs' => array_values(array_filter(
                    $this->presenter->stages($itinerary)['legs'],
                    fn (array $l) => $l['kind'] === ItineraryTrack::KIND_STAGE,
                )),
            ],
            'day' => $leg->day,
            'nearby' => fn () => $this->plan->nearby($itinerary, $leg, $request->user()),
            'stops' => fn () => $this->plan->stops($itinerary),
            'today' => BookingReminders::today(),
            'canEdit' => $request->user()->can('update', $itinerary),
        ]);
    }

    public function store(Request $request, Itinerary $itinerary, StopPlacer $placer): RedirectResponse
    {
        Gate::authorize('update', $itinerary);

        $data = $request->validate([
            // Sem dia: fica no que passar mais perto.
            'leg_id' => ['present', 'nullable', 'integer'],
            'kind' => ['required', Rule::enum(StopKind::class)],
            'poi_id' => ['nullable', 'integer'],
            'name' => ['required_without:poi_id', 'nullable', 'string', 'max:200'],
            'lat' => ['nullable', 'required_with:lon', 'numeric', 'between:-90,90'],
            'lon' => ['nullable', 'required_with:lat', 'numeric', 'between:-180,180'],
            ...$this->planning(),
        ], attributes: ['name' => 'nome', 'remind_on' => 'data do lembrete', 'note' => 'nota']);

        $leg = $data['leg_id'] === null ? null : ($itinerary->stages()->whereKey((int) $data['leg_id'])->first()
            ?? throw ValidationException::withMessages(['leg_id' => 'Escolhe um dia desta rota.']));
        $kind = StopKind::from($data['kind']);
        $stop = new ItineraryStop([
            'itinerary_track_id' => $leg?->id,
            'kind' => $kind,
            'name' => $data['name'] ?? '',
            'note' => $data['note'] ?? null,
            // Dormir pede quase sempre reserva; comer e visitar, só se a pessoa disser.
            'booking' => array_key_exists('booking', $data)
                ? $data['booking']
                : ($kind === StopKind::Sleep ? ItineraryStop::BOOKING_TODO : null),
            'remind_on' => $data['remind_on'] ?? null,
        ]);

        if (isset($data['poi_id'])) {
            $poi = Poi::query()->visibleTo($request->user())->withCoordinates()->whereKey((int) $data['poi_id'])->first()
                ?? throw ValidationException::withMessages(['poi_id' => 'Esse sítio já não existe.']);

            if ($itinerary->stops()->where('kind', $kind)->where('poi_id', $poi->id)
                ->when($leg, fn ($q) => $q->where('itinerary_track_id', $leg?->id))->exists()) {
                return back();
            }

            $stop->fill(['poi_id' => $poi->id, 'name' => $poi->name]);
            $stop->setLocation((float) $poi->getAttribute('lat'), (float) $poi->getAttribute('lon'));
        } elseif (isset($data['lat'], $data['lon'])) {
            $stop->setLocation((float) $data['lat'], (float) $data['lon']);
        }

        $itinerary->stops()->save($stop);

        if ($leg === null) {
            $placer->place($itinerary, $stop);
        }

        return back();
    }

    public function update(Request $request, Itinerary $itinerary, ItineraryStop $stop): RedirectResponse
    {
        Gate::authorize('update', $itinerary);

        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:200'],
            'leg_id' => ['sometimes', 'required', Rule::exists('itinerary_tracks', 'id')
                ->where('itinerary_id', $itinerary->id)->where('kind', ItineraryTrack::KIND_STAGE)],
            'lat' => ['required_with:lon', 'numeric', 'between:-90,90'],
            'lon' => ['required_with:lat', 'numeric', 'between:-180,180'],
            ...$this->planning(),
        ], attributes: ['name' => 'nome', 'leg_id' => 'dia', 'remind_on' => 'data do lembrete', 'note' => 'nota']);

        if (isset($data['leg_id'])) {
            $data['itinerary_track_id'] = $data['leg_id'];
            unset($data['leg_id']);
        }

        // Um sítio da base fica onde a ficha diz; só se marca o local dos próprios.
        if (isset($data['lat'], $data['lon']) && $stop->poi_id === null) {
            $stop->setLocation((float) $data['lat'], (float) $data['lon']);
        }
        unset($data['lat'], $data['lon']);

        $stop->fill($data)->save();

        return back();
    }

    public function destroy(Itinerary $itinerary, ItineraryStop $stop): RedirectResponse
    {
        Gate::authorize('update', $itinerary);

        $stop->delete();

        return back();
    }

    /**
     * O dia passa a acabar onde se dorme.
     */
    public function endDay(Request $request, Itinerary $itinerary, ItineraryStop $stop): RedirectResponse
    {
        Gate::authorize('update', $itinerary);
        abort_unless($stop->kind === StopKind::Sleep, 404);

        try {
            $this->plan->endDayAt($request->user(), $itinerary, $stop);
        } catch (TrackParseException $e) {
            throw ValidationException::withMessages(['stop' => $e->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "O dia acaba agora em {$stop->name}."]);

        return back();
    }

    public function calendar(Itinerary $itinerary, PlanCalendar $calendar): HttpResponse
    {
        Gate::authorize('viewPlan', $itinerary);

        return response($calendar->write($itinerary), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.$itinerary->slug.'.ics"',
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function planning(): array
    {
        return [
            'note' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'booking' => ['sometimes', 'nullable', Rule::in([ItineraryStop::BOOKING_TODO, ItineraryStop::BOOKING_DONE])],
            'remind_on' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:'.BookingReminders::today()],
        ];
    }
}
