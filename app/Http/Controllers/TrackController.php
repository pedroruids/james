<?php

namespace App\Http\Controllers;

use App\Enums\ActivityType;
use App\Enums\Visibility;
use App\Http\Requests\Tracks\StoreTrackRequest;
use App\Http\Resources\TrackResource;
use App\Itineraries\GpxWriter;
use App\Itineraries\StagePlanner;
use App\Models\ItineraryEntry;
use App\Models\Track;
use App\Models\TrackSegment;
use App\Support\Memory;
use App\Tracks\TrackFilters;
use App\Tracks\TrackImporter;
use App\Tracks\TrackParseException;
use App\Tracks\TrackPlaces;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TrackController extends Controller
{
    /** Simplificação (graus, ~10 m) das linhas na lista/mapa geral. */
    private const LIST_TOLERANCE = 0.0001;

    public function index(Request $request): Response
    {
        $user = $request->user();
        $filters = TrackFilters::fromRequest($request);
        $query = fn () => $filters->apply(Track::query()->visibleTo($user), $user);

        // Em funções: ao mudar de página da lista, os inícios no mapa não voltam a ser pedidos.
        return Inertia::render('tracks/index', [
            'tracks' => fn () => TrackResource::collection($query()
                ->withGeoJson(self::LIST_TOLERANCE)
                ->with('user:id,name')
                ->withCount('seals')
                ->latest()
                ->latest('id')
                ->paginate(50)
                ->withQueryString()),
            'starts' => fn () => $this->starts($query()),
            'activityTypes' => ActivityType::options(),
            'filters' => $filters->toArray(),
        ]);
    }

    /**
     * Um trilho como vem na lista, para o juntar aos escolhidos a partir do mapa.
     */
    public function summary(Request $request, int $track): JsonResponse
    {
        $model = Track::query()
            ->withGeoJson(self::LIST_TOLERANCE)
            ->with('user:id,name')
            ->withCount('seals')
            ->findOrFail($track);

        Gate::authorize('view', $model);

        return response()->json((new TrackResource($model))->resolve($request));
    }

    public function create(): Response
    {
        return Inertia::render('tracks/create', [
            'activityTypes' => ActivityType::options(),
            'maxUploadKb' => config('james.max_upload_kb'),
        ]);
    }

    public function store(StoreTrackRequest $request, TrackImporter $importer): RedirectResponse
    {
        try {
            $track = $importer->import(
                $request->user(),
                $request->file('file'),
                $request->safe()->except(['file', 'split']),
            );
        } catch (TrackParseException $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        }

        // Aparece no feed (de todos, se for público; só no do autor, se for privado).
        ItineraryEntry::forTrack($track);

        return to_route($request->boolean('split') ? 'tracks.split' : 'tracks.show', $track);
    }

    public function show(Request $request, int $track, TrackPlaces $places): Response
    {
        $model = Track::query()->withGeoJson()->with('user:id,name')->findOrFail($track);

        Gate::authorize('view', $model);
        $user = $request->user();

        return Inertia::render('tracks/show', [
            'track' => fn () => (new TrackResource($model))->resolve($request),
            // Os sítios que quem está a ver juntou a este trilho.
            'places' => fn () => $user ? $places->list($model, $user) : [],
            'canUpdate' => $request->user()?->can('update', $model) ?? false,
            'canDelete' => $request->user()?->can('delete', $model) ?? false,
            'segments' => $this->segments($request, $model),
            'seals' => $model->sealSummary($request->user(), withNames: true),
            'canSeal' => $request->user()?->can('seal', $model) ?? false,
            'canSplit' => $request->user() !== null && $model->distance_m >= StagePlanner::MIN_TRACK_M,
        ]);
    }

    public function download(Track $track): StreamedResponse
    {
        Gate::authorize('view', $track);

        $filename = str($track->name)->slug()->append('.', $track->source_format)->toString();

        return Storage::disk($track->source_disk)->download($track->source_path, $filename);
    }

    /**
     * Sempre em GPX, para levar para o aparelho: um FIT ou TCX é uma atividade
     * gravada, que os aparelhos não abrem como percurso a seguir.
     */
    public function gpx(int $track, GpxWriter $writer): StreamedResponse|HttpResponse
    {
        $model = Track::query()->findOrFail($track);

        if ($model->source_format === 'gpx') {
            return $this->download($model);
        }

        Gate::authorize('view', $model);
        Memory::forLargeTracks();

        $gpx = $writer->write($model->name, [[
            'name' => $model->name,
            'type' => $model->activity_type->value,
            'coordinates' => Track::query()->withGeoJson()->findOrFail($track)->coordinates(),
        ]]);

        return response($gpx, 200, [
            'Content-Type' => 'application/gpx+xml',
            'Content-Disposition' => 'attachment; filename="'.(str($model->name)->slug()->toString() ?: 'trilho').'.gpx"',
        ]);
    }

    /** Tornar público ou privado. */
    public function update(Request $request, Track $track): RedirectResponse
    {
        Gate::authorize('update', $track);

        $track->update($request->validate([
            'visibility' => ['required', Rule::enum(Visibility::class)],
        ]));

        // Os trilhos importados em lote só entram no feed quando são publicados.
        if ($track->visibility === Visibility::Public
            && ! $track->segments()->exists()
            && ! ItineraryEntry::query()->where('track_id', $track->id)->exists()) {
            ItineraryEntry::forTrack($track);
        }

        return back();
    }

    public function destroy(Track $track): RedirectResponse
    {
        Gate::authorize('delete', $track);

        Storage::disk($track->source_disk)->delete($track->source_path);
        $track->delete();

        return to_route('tracks.index');
    }

    /**
     * Onde começa cada trilho, para os ícones do mapa.
     *
     * @param  Builder<Track>  $query
     * @return list<array<string, mixed>>
     */
    private function starts(Builder $query): array
    {
        return array_values($query
            ->select(['id', 'name', 'activity_type', 'distance_m'])
            ->selectRaw('ST_X(ST_StartPoint(geom)) AS start_lon, ST_Y(ST_StartPoint(geom)) AS start_lat')
            ->orderBy('name')
            ->get()
            ->map(fn (Track $track) => [
                'id' => $track->id,
                'name' => $track->name,
                'distance_m' => round($track->distance_m),
                'activity_type' => $track->activity_type->value,
                'lon' => round((float) $track->getAttribute('start_lon'), 5),
                'lat' => round((float) $track->getAttribute('start_lat'), 5),
            ])
            ->all());
    }

    /**
     * Troços de um trilho feito no editor, com o crédito aos trilhos de origem
     * (só se continuarem visíveis para quem está a ver).
     *
     * @return list<array<string, mixed>>
     */
    private function segments(Request $request, Track $track): array
    {
        return array_values($track->segments()->with('sourceTrack.user:id,name')->get()
            ->map(function (TrackSegment $segment) use ($request) {
                $source = $segment->sourceTrack;
                $visible = $source && Gate::forUser($request->user())->allows('view', $source);

                return [
                    'position' => $segment->position,
                    'kind' => $segment->kind,
                    'distance_m' => $segment->distance_m,
                    'source' => $visible ? [
                        'id' => $source->id,
                        'name' => $source->name,
                        'author' => $source->user->name,
                    ] : null,
                ];
            })
            ->all());
    }
}
