<?php

namespace App\Weather;

use App\Enums\MemberRole;
use App\Models\Itinerary;
use App\Models\ItineraryEntry;
use App\Models\User;
use App\Notifications\WeatherAlert;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Na véspera, avisa quem faz a rota de que há mau tempo no dia seguinte. Uma vez por dia
 * e por pessoa; sem perigos, não diz nada.
 */
class EveningBefore
{
    /** Uma rota com partida há mais tempo do que isto já não está a decorrer. */
    private const MAX_DAYS = 120;

    public function __construct(private readonly RouteWeather $weather, private readonly StageDates $dates) {}

    public function send(): int
    {
        $tomorrow = DayForecast::today()->addDay();
        $oldest = $tomorrow->subDays(self::MAX_DAYS);
        $sent = 0;

        Itinerary::query()
            ->withoutOfficial()
            ->where(fn (Builder $q) => $q
                ->whereBetween('starts_on', [$oldest->toDateString(), $tomorrow->toDateString()])
                ->orWhereHas('entries', fn (Builder $e) => $e
                    ->where('type', ItineraryEntry::TYPE_START)
                    ->where('started_at', '>=', $oldest)))
            ->with('user')
            ->chunkById(50, function ($itineraries) use ($tomorrow, &$sent) {
                foreach ($itineraries as $itinerary) {
                    $sent += $this->sendFor($itinerary, $tomorrow->toDateString());
                }
            });

        return $sent;
    }

    private function sendFor(Itinerary $itinerary, string $tomorrow): int
    {
        $stages = $itinerary->stages()->get();
        /** @var array<int, list<array<string, mixed>>> $alerts por etapa: quem anda junto só pede uma vez */
        $alerts = [];
        $sent = 0;

        foreach ($this->crew($itinerary) as $user) {
            $legId = array_search($tomorrow, $this->dates->of($itinerary, $stages, $user), true);
            $leg = $legId === false ? null : $stages->firstWhere('id', $legId);
            if ($leg === null) {
                continue;
            }

            $alerts[$leg->id] ??= $this->weather->days($itinerary, collect([$leg]), [$leg->id => $tomorrow])[0]['alerts'];
            if ($alerts[$leg->id] === []) {
                continue;
            }

            // Marca primeiro: dois comandos ao mesmo tempo não avisam duas vezes.
            $claimed = DB::table('weather_notices')->insertOrIgnore([
                'user_id' => $user->id, 'itinerary_id' => $itinerary->id, 'date' => $tomorrow, 'created_at' => now(),
            ]);

            if ($claimed === 1) {
                $user->notify(new WeatherAlert($itinerary, $leg, $alerts[$leg->id]));
                $sent++;
            }
        }

        return $sent;
    }

    /**
     * O dono e os companheiros que ainda não terminaram.
     *
     * @return Collection<int, User>
     */
    private function crew(Itinerary $itinerary): Collection
    {
        $ended = $itinerary->entries()->where('type', ItineraryEntry::TYPE_END)->pluck('user_id');

        return collect([$itinerary->user])
            ->concat($itinerary->members()->where('role', MemberRole::Companion->value)->with('user')->get()->pluck('user'))
            ->reject(fn (User $user) => $ended->contains($user->id))
            ->values();
    }
}
