<?php

namespace App\Http\Controllers;

use App\Enums\ActivityType;
use App\Enums\Visibility;
use App\Http\Requests\Tracks\StoreTrackRequest;
use App\Http\Resources\TrackResource;
use App\Itineraries\StagePlanner;
use App\Models\ItineraryEntry;
use App\Models\Track;
use App\Models\TrackSegment;
use App\Tracks\TrackImporter;
use App\Tracks\TrackParseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
        $tracks = Track::query()
            ->visibleTo($request->user())
            ->when($request->query('activity'), fn ($q, $type) => $q->where('activity_type', $type))
            ->withGeoJson(self::LIST_TOLERANCE)
            ->with('user:id,name')
            ->withCount('seals')
            ->latest()
            ->paginate(50)
            ->withQueryString();

        return Inertia::render('tracks/index', [
            'tracks' => TrackResource::collection($tracks),
            'activityTypes' => ActivityType::options(),
            'filters' => ['activity' => $request->query('activity')],
        ]);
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

    public function show(Request $request, int $track): Response
    {
        $model = Track::query()->withGeoJson()->with('user:id,name')->findOrFail($track);

        Gate::authorize('view', $model);

        return Inertia::render('tracks/show', [
            'track' => (new TrackResource($model))->resolve($request),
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
