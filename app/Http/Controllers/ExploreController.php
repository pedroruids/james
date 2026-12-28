<?php

namespace App\Http\Controllers;

use App\Enums\ActivityType;
use App\Itineraries\CaminhoPresenter;
use App\Itineraries\ItineraryPresenter;
use App\Models\Caminho;
use App\Models\Itinerary;
use App\Models\ItineraryTrack;
use App\Models\Poi;
use App\Models\Track;
use App\Models\User;
use App\Support\Search;
use App\Tracks\TrackFilters;
use App\Tracks\TrackStarts;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Explorar: Caminhos, rotas, trilhos e sítios na mesma pesquisa. Cada Caminho
 * aparece uma vez, não etapa a etapa. As listas completas têm a sua página.
 */
class ExploreController extends Controller
{
    private const SHOWN = 5;

    public function __construct(
        private readonly CaminhoPresenter $caminhos,
        private readonly ItineraryPresenter $itineraries,
    ) {}

    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        $text = $request->string('q')->trim()->limit(100, '')->toString();

        $caminhos = Caminho::query()->has('plans')
            ->when($text !== '', fn (Builder $q) => $q->where(fn (Builder $any) => $any
                ->where(fn (Builder $name) => Search::whereContains($name, 'caminhos.name', $text))
                ->orWhere(fn (Builder $start) => Search::whereContains($start, 'caminhos.starts_at', $text))));
        $itineraries = Itinerary::query()->visibleTo($user)->withoutOfficial()
            ->when($text !== '', fn (Builder $q) => Search::whereContains($q, 'itineraries.name', $text));
        $tracks = TrackFilters::withoutCaminhos(Track::query()->visibleTo($user))
            ->when($text !== '', fn (Builder $q) => Search::whereContains($q, 'tracks.name', $text));

        return Inertia::render('explore', [
            'q' => $text ?: null,
            'caminhos' => [
                'total' => (clone $caminhos)->count(),
                'data' => (clone $caminhos)->orderBy('position')->limit($text === '' ? 3 : self::SHOWN)->get()
                    ->map(fn (Caminho $c) => $this->caminhos->summary($c)),
            ],
            'itineraries' => [
                'total' => (clone $itineraries)->count(),
                'data' => $itineraries->with('user:id,name')->withTotals()->latest()->latest('id')
                    ->limit(self::SHOWN)->get()
                    ->map(fn (Itinerary $i) => $this->itineraries->listItem($i)),
            ],
            'tracks' => [
                'total' => (clone $tracks)->count(),
                'data' => (clone $tracks)->latest()->latest('id')->limit(self::SHOWN)
                    ->get(['id', 'name', 'activity_type', 'distance_m', 'elevation_gain_m'])
                    ->map(fn (Track $t) => [
                        'id' => $t->id,
                        'name' => $t->name,
                        'activity_type' => $t->activity_type->value,
                        'activity_label' => $t->activity_type->label(),
                        'distance_m' => $t->distance_m,
                        'elevation_gain_m' => $t->elevation_gain_m,
                    ]),
            ],
            // São muitos milhares: só com uma pesquisa se mostram pelo nome.
            'places' => $text === '' ? null : $this->places($text, $user),
            'starts' => [...$this->caminhoStarts($caminhos), ...TrackStarts::of($tracks)],
        ]);
    }

    /**
     * @return array{total: int, data: list<array<string, mixed>>}
     */
    private function places(string $text, ?User $user): array
    {
        $query = Search::whereContains(
            Poi::query()->visibleTo($user)->where('status', '!=', Poi::STATUS_REJECTED),
            'pois.name',
            $text,
        );

        return [
            'total' => (clone $query)->count(),
            'data' => array_values($query->with('category:id,name,group')->orderBy('name')->limit(self::SHOWN)->get()
                ->map(fn (Poi $poi) => [
                    'id' => $poi->id,
                    'name' => $poi->name,
                    'category' => $poi->category->name,
                    'group' => $poi->category->group,
                    'stamps' => $poi->stamps,
                ])
                ->all()),
        ];
    }

    /**
     * Um ícone por Caminho, onde começa a primeira etapa. O id vai negativo,
     * para não se confundir com o de um trilho.
     *
     * @param  Builder<Caminho>  $caminhos
     * @return list<array<string, mixed>>
     */
    private function caminhoStarts(Builder $caminhos): array
    {
        $caminhos = (clone $caminhos)->get(['id', 'slug', 'name'])->keyBy('id');
        $first = ItineraryTrack::query()
            ->join('itineraries', 'itineraries.id', '=', 'itinerary_tracks.itinerary_id')
            ->whereIn('itineraries.caminho_id', $caminhos->keys())
            ->where('itinerary_tracks.kind', ItineraryTrack::KIND_STAGE)
            ->where('itinerary_tracks.day', 1)
            ->orderByRaw("itineraries.mode = 'foot' DESC")
            ->get(['itineraries.caminho_id', 'itinerary_tracks.track_id'])
            ->unique('caminho_id');
        $starts = array_column(TrackStarts::of(Track::query()->whereKey($first->pluck('track_id'))), null, 'id');
        $pins = [];

        foreach ($first as $leg) {
            $caminho = $caminhos->get((int) $leg->getAttribute('caminho_id'));
            $start = $starts[$leg->track_id] ?? null;

            if ($caminho && $start) {
                $pins[] = [
                    ...$start,
                    'id' => -$caminho->id,
                    'name' => $caminho->name,
                    'activity_type' => ActivityType::Pilgrimage->value,
                    'slug' => $caminho->slug,
                ];
            }
        }

        return $pins;
    }
}
