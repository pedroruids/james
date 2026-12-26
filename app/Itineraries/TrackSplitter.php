<?php

namespace App\Itineraries;

use App\Models\Itinerary;
use App\Models\Track;
use App\Models\User;
use App\Support\Memory;
use App\Tracks\Editor\TrackComposer;
use App\Tracks\Editor\TrackSlice;
use App\Tracks\Editor\TrackSlicer;
use App\Tracks\TrackParseException;
use App\Tracks\TrackPoint;
use App\Tracks\TrackProfile;
use Illuminate\Support\Facades\DB;

/**
 * Transforma um trilho grande numa rota de vários dias: um trilho novo por
 * etapa, com o crédito ao original em `track_segments`. O original não muda.
 */
class TrackSplitter
{
    public function __construct(
        private readonly TrackSlicer $slicer,
        private readonly TrackComposer $composer,
    ) {}

    public function profile(Track $track): TrackProfile
    {
        Memory::forLargeTracks();
        $points = $this->slicer->sliceFractions($track, 0.0, 1.0)->points;

        if ($points === []) {
            throw new TrackParseException('Esse trilho não tem pontos suficientes.');
        }

        return TrackProfile::fromPoints($points);
    }

    /**
     * @param  array{name: string, description?: ?string, activity_type: string, visibility: string, starts_on?: ?string}  $attributes
     * @param  list<array{distance_m: float, name: string}>  $cuts  fins de etapa, por ordem
     *
     * @throws TrackParseException
     */
    public function split(User $user, Track $track, array $attributes, array $cuts, string $startName, string $endName): Itinerary
    {
        $profile = $this->profile($track);
        $total = $profile->distanceM();
        $ends = [...$cuts, ['distance_m' => $total, 'name' => $endName]];
        $previous = 0.0;

        foreach ($ends as $end) {
            // 1 m de folga para os arredondamentos do browser.
            if (StagePlanner::MIN_STAGE_M - 1 > $end['distance_m'] - $previous) {
                throw new TrackParseException('Cada etapa tem de ter pelo menos 500 m.');
            }
            $previous = $end['distance_m'];
        }

        return DB::transaction(function () use ($user, $track, $attributes, $profile, $ends, $startName) {
            /** @var Itinerary $itinerary */
            $itinerary = $user->itineraries()->create($attributes);
            $from = 0.0;
            $fromName = $startName;

            foreach ($ends as $index => $end) {
                $to = $index === count($ends) - 1 ? 1.0 : $profile->fractionAt($end['distance_m']);
                $name = "{$fromName} → {$end['name']}";

                $stage = $this->composer->composeSlices($user, [$this->slice($track, $from, $to)], [
                    'name' => "{$itinerary->name} · {$name}",
                    'activity_type' => $itinerary->activity_type->value,
                    'visibility' => $itinerary->visibility->forTracks()->value,
                ]);

                $itinerary->legs()->create([
                    'track_id' => $stage->id,
                    'kind' => 'stage',
                    'position' => $index + 1,
                    'day' => $index + 1,
                    'name' => $name,
                ]);

                $from = $to;
                $fromName = $end['name'];
            }

            return $itinerary;
        });
    }

    /**
     * Na base, um trilho sem altitude tem zeros: sem isto as etapas passavam
     * a dizer que estão ao nível do mar.
     */
    private function slice(Track $track, float $from, float $to): TrackSlice
    {
        $slice = $this->slicer->sliceFractions($track, $from, $to);

        if ($track->elevation_gain_m !== null) {
            return $slice;
        }

        return new TrackSlice(
            $slice->trackId,
            $slice->fromFraction,
            $slice->toFraction,
            array_map(fn (TrackPoint $p) => new TrackPoint(lat: $p->lat, lon: $p->lon), $slice->points),
            $slice->distanceM,
        );
    }
}
