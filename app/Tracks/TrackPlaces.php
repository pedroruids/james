<?php

namespace App\Tracks;

use App\Courses\CoursePlace;
use App\Itineraries\StopPlacer;
use App\Models\Itinerary;
use App\Models\ItineraryStop;
use App\Models\ItineraryTrack;
use App\Models\Track;
use App\Models\TrackPlace;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * Os sítios que uma pessoa juntou a um trilho.
 */
class TrackPlaces
{
    public function __construct(private readonly StopPlacer $placer) {}

    /**
     * Pela ordem em que aparecem no trilho.
     *
     * @return list<array<string, mixed>>
     */
    public function list(Track $track, User $user): array
    {
        // Em 3857 a fração ao longo da linha é proporcional à distância no terreno.
        $places = TrackPlace::query()
            ->where('track_places.track_id', $track->id)
            ->where('track_places.user_id', $user->id)
            ->withCoordinates()
            ->join('tracks AS t', 't.id', '=', 'track_places.track_id')
            ->selectRaw(<<<'SQL'
                ST_LineLocatePoint(
                    ST_Transform(ST_Force2D(t.geom), 3857), ST_Transform(track_places.location, 3857)
                ) * t.distance_m AS at_m,
                ST_Distance(ST_Force2D(t.geom)::geography, track_places.location::geography) AS away_m
                SQL)
            ->with('poi.category')
            ->orderByRaw('at_m, track_places.id')
            ->get();

        return array_values($places->map(fn (TrackPlace $place) => [
            'id' => $place->id,
            'kind' => $place->kind->value,
            'name' => $place->name,
            'lat' => (float) $place->getAttribute('lat'),
            'lon' => (float) $place->getAttribute('lon'),
            'at_m' => (float) $place->getAttribute('at_m'),
            'away_m' => (float) $place->getAttribute('away_m'),
            'poi' => $place->poi ? ['id' => $place->poi->id, 'category' => $place->poi->category->name] : null,
        ])->all());
    }

    /**
     * Os que vão no ficheiro para o aparelho.
     *
     * @return list<CoursePlace>
     */
    public function forCourse(Track $track, ?User $user): array
    {
        return $user === null ? [] : array_values($this->of($track, $user)
            ->map(fn (TrackPlace $place) => new CoursePlace(
                name: $place->name,
                lat: (float) $place->getAttribute('lat'),
                lon: (float) $place->getAttribute('lon'),
                kind: $place->kind,
                poiId: $place->poi_id,
            ))->all());
    }

    /**
     * O trilho entrou numa rota da pessoa: os sítios dele passam para o plano.
     * Numa variante, ou num trilho dividido em vários dias, cada um vai para o
     * dia que passa mais perto.
     */
    public function copyTo(Itinerary $itinerary, Track $track, User $user, ?ItineraryTrack $leg = null): void
    {
        $stage = $leg?->kind === ItineraryTrack::KIND_STAGE ? $leg : null;

        foreach ($this->of($track, $user) as $place) {
            $stop = new ItineraryStop([
                'itinerary_track_id' => $stage?->id,
                'poi_id' => $place->poi_id,
                'kind' => $place->kind,
                'name' => $place->name,
            ]);
            $stop->setLocation((float) $place->getAttribute('lat'), (float) $place->getAttribute('lon'));
            $itinerary->stops()->save($stop);

            if ($stage === null) {
                $this->placer->place($itinerary, $stop);
            }
        }
    }

    /**
     * @return Collection<int, TrackPlace>
     */
    private function of(Track $track, User $user): Collection
    {
        return TrackPlace::query()
            ->where('track_id', $track->id)
            ->where('user_id', $user->id)
            ->withCoordinates()
            ->orderBy('id')
            ->get();
    }
}
