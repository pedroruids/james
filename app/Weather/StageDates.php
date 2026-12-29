<?php

namespace App\Weather;

use App\Itineraries\RouteRecordings;
use App\Models\Itinerary;
use App\Models\ItineraryTrack;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * A data de cada dia de uma rota para uma pessoa: conta-se da partida (a que ela disse, ou a
 * marcada) e, depois de gravar, do último dia feito, porque pode ter parado para descansar.
 */
class StageDates
{
    public function __construct(private readonly RouteRecordings $recordings) {}

    /**
     * @param  iterable<ItineraryTrack>  $stages
     * @return array<int, string> id da etapa => AAAA-MM-DD; vazio sem data de partida
     */
    public function of(Itinerary $itinerary, iterable $stages, ?User $user): array
    {
        $does = $user !== null && $user->can('start', $itinerary);
        $departure = $this->recordings->departure(
            $does ? $itinerary->startOf($user)?->started_at : null,
            $itinerary->starts_on,
        );

        if ($departure === null) {
            return [];
        }

        $made = $does ? collect($this->recordings->done($itinerary, $user))->where('done', true)->keyBy('leg_id') : collect();
        $anchor = [1, $departure];
        $dates = [];

        foreach ($stages as $stage) {
            $date = $made->get($stage->id)['date'] ?? null;
            if ($date !== null) {
                $anchor = [(int) $stage->day, Carbon::parse($date)];
            }
            $dates[$stage->id] = $anchor[1]->copy()->addDays((int) $stage->day - $anchor[0])->toDateString();
        }

        return $dates;
    }
}
