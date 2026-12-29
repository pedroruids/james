<?php

namespace App\Weather;

use App\Enums\TravelMode;
use App\Models\Itinerary;
use App\Models\ItineraryTrack;
use App\Models\Track;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * O tempo em cada dia de uma rota com data de partida.
 */
class RouteWeather
{
    public function __construct(private readonly DayForecast $forecast, private readonly StageDates $dates) {}

    /**
     * @return list<array<string, mixed>> um por etapa com data, pela ordem
     */
    public function for(Itinerary $itinerary, ?User $user): array
    {
        $stages = $itinerary->stages()->get();

        return $this->days($itinerary, $stages, $this->dates->of($itinerary, $stages, $user));
    }

    /**
     * @param  Collection<int, ItineraryTrack>  $stages
     * @param  array<int, string>  $dates
     * @return list<array<string, mixed>>
     */
    public function days(Itinerary $itinerary, Collection $stages, array $dates): array
    {
        $stages = $stages->filter(fn (ItineraryTrack $s) => isset($dates[$s->id]))->values();
        $tracks = Track::query()
            ->whereIn('id', $stages->pluck('track_id'))
            ->withGeoJson(Passage::TOLERANCE)
            ->get()
            ->keyBy('id');

        $days = [];
        foreach ($stages as $stage) {
            /** @var Track $track */
            $track = $tracks[$stage->track_id];
            $days[] = ['track' => $track, 'date' => $dates[$stage->id]];
        }

        $weather = $this->forecast->days($days, self::mode($itinerary));

        return array_values($stages->map(fn (ItineraryTrack $stage, int $i) => [
            'leg_id' => $stage->id,
            'day' => $stage->day,
            ...$weather[$i],
        ])->all());
    }

    public static function mode(Itinerary $itinerary): TravelMode
    {
        return $itinerary->mode ?? $itinerary->activity_type->travelMode() ?? TravelMode::Foot;
    }
}
