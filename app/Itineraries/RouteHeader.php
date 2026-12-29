<?php

namespace App\Itineraries;

use App\Models\Itinerary;
use App\Models\ItineraryEntry;
use App\Models\User;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Gate;

/**
 * O cabeçalho comum às partes de uma rota (percurso, dormir e comer, feed e
 * pessoas): que separadores há e em que fase está, para destacar um só botão.
 */
class RouteHeader
{
    /** Antes de partir: enviar para o aparelho. */
    public const BEFORE = 'before';

    /** Chegou o dia e ainda não começou: começar. */
    public const DEPARTURE = 'departure';

    /** Já começou: publicar no feed. */
    public const STARTED = 'started';

    /** Terminou, no último dia ou antes: nada em destaque. */
    public const ENDED = 'ended';

    /**
     * @return array{phase: string, can_edit: bool, can_plan: bool, has_people: bool, feed_places: list<array{leg_id: int|null, poi_id: int|null}>}
     */
    public function for(Itinerary $itinerary, ?User $user): array
    {
        $gate = Gate::forUser($user);
        $days = $itinerary->stages()->count();
        $insider = $gate->allows('viewPlan', $itinerary);

        return [
            'phase' => $user === null ? self::BEFORE : $this->phase($itinerary, $user, $days),
            'can_edit' => $gate->allows('update', $itinerary),
            'can_plan' => $insider && $days > 0,
            'has_people' => $insider,
            // Os sítios do feed também vão no ficheiro para o aparelho.
            'feed_places' => $gate->allows('viewFeed', $itinerary) ? $this->feedPlaces($itinerary) : [],
        ];
    }

    public function phase(Itinerary $itinerary, User $user, int $days): string
    {
        if (! $user->can('start', $itinerary)) {
            return self::BEFORE;
        }

        $marks = $itinerary->entries()
            ->whereIn('type', ItineraryEntry::INSIDER_TYPES)
            ->where('user_id', $user->id)
            ->pluck('type');

        if ($marks->isNotEmpty()) {
            return $marks->contains(ItineraryEntry::TYPE_END) ? self::ENDED : self::STARTED;
        }

        if ($itinerary->starts_on === null || $days === 0) {
            return self::BEFORE;
        }

        $today = BookingReminders::today();
        $lastDay = Date::parse($itinerary->starts_on)->addDays($days - 1)->toDateString();

        return $itinerary->starts_on->toDateString() <= $today && $today <= $lastDay
            ? self::DEPARTURE
            : self::BEFORE;
    }

    /**
     * @return list<array{leg_id: int|null, poi_id: int|null}>
     */
    private function feedPlaces(Itinerary $itinerary): array
    {
        return array_values($itinerary->entries()
            ->where('type', ItineraryEntry::TYPE_POI)
            ->whereNotNull('location')
            ->get(['id', 'itinerary_track_id', 'poi_id'])
            ->map(fn (ItineraryEntry $entry) => [
                'leg_id' => $entry->itinerary_track_id,
                'poi_id' => $entry->poi_id,
            ])
            ->all());
    }
}
