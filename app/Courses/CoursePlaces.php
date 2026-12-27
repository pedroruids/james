<?php

namespace App\Courses;

use App\Enums\StopKind;
use App\Models\Itinerary;
use App\Models\ItineraryEntry;
use App\Models\ItineraryStop;
use App\Models\ItineraryTrack;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Os sítios de uma rota que vão no ficheiro: as paragens do plano (só para quem
 * o pode ver) e os POIs do feed.
 */
class CoursePlaces
{
    /**
     * @return list<array{leg_id: int|null, place: CoursePlace}>
     */
    public function all(Itinerary $itinerary, ?User $viewer): array
    {
        $gate = Gate::forUser($viewer);
        $found = [];

        if ($gate->allows('viewPlan', $itinerary)) {
            $stops = ItineraryStop::query()
                ->where('itinerary_id', $itinerary->id)
                ->whereNotNull('location')
                ->withCoordinates()
                ->orderBy('id')
                ->get();

            foreach ($stops as $stop) {
                $found[] = ['leg_id' => $stop->itinerary_track_id, 'place' => new CoursePlace(
                    name: $stop->name,
                    lat: (float) $stop->getAttribute('lat'),
                    lon: (float) $stop->getAttribute('lon'),
                    kind: $stop->kind,
                    note: $stop->note,
                    poiId: $stop->poi_id,
                )];
            }
        }

        if ($gate->allows('viewFeed', $itinerary)) {
            $entries = $itinerary->entries()
                ->where('type', ItineraryEntry::TYPE_POI)
                ->whereNotNull('location')
                ->withCoordinates()
                ->with('poi.category')
                ->get();

            foreach ($entries as $entry) {
                $name = $entry->title ?? $entry->poi?->name;
                if ($name === null) {
                    continue;
                }

                $found[] = ['leg_id' => $entry->itinerary_track_id, 'place' => new CoursePlace(
                    name: $name,
                    lat: (float) $entry->getAttribute('lat'),
                    lon: (float) $entry->getAttribute('lon'),
                    kind: match ($entry->poi?->category->group) {
                        'dormir' => StopKind::Sleep,
                        'comer' => StopKind::Eat,
                        'ver' => StopKind::Visit,
                        default => null,
                    },
                    note: $entry->body,
                    poiId: $entry->poi_id,
                )];
            }
        }

        // O mesmo sítio pode estar no plano e no feed.
        $seen = [];

        return array_values(array_filter($found, function (array $row) use (&$seen) {
            $key = $row['place']->poiId;
            if ($key === null) {
                return true;
            }
            $key = $row['leg_id'].'-'.$key;
            if (isset($seen[$key])) {
                return false;
            }

            return $seen[$key] = true;
        }));
    }

    /**
     * Os sítios de um dia ou variante: os que lhe estão atribuídos e, dos que não
     * têm dia (e, numa variante, dos do dia que ela substitui), os que ficam perto.
     *
     * @param  list<list<float>>  $coordinates
     * @return list<CoursePlace>
     */
    public function forLeg(Itinerary $itinerary, ItineraryTrack $leg, array $coordinates, ?User $viewer): array
    {
        $line = new Course('', $itinerary->activity_type, $coordinates);
        $places = [];

        foreach ($this->all($itinerary, $viewer) as ['leg_id' => $legId, 'place' => $place]) {
            $near = $legId === null || $legId === $leg->alternative_to_id;

            if ($legId === $leg->id || ($near && ($line->awayFrom($place) ?? INF) <= Course::MAX_AWAY_M)) {
                $places[] = $place;
            }
        }

        return $places;
    }
}
