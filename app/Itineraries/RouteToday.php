<?php

namespace App\Itineraries;

use App\Enums\StopKind;
use App\Models\Itinerary;
use App\Models\ItineraryTrack;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * A rota que interessa agora no ecrã inicial da app: a que está a decorrer, com
 * o dia de hoje, ou a próxima, com o que falta escolher.
 */
class RouteToday
{
    public const ONGOING = 'ongoing';

    public const UPCOMING = 'upcoming';

    /** Dias de folga (descansos) antes de dar por acabada uma rota sem gravações. */
    private const GRACE_DAYS = 3;

    public function __construct(
        private readonly RouteRecordings $recordings,
        private readonly ItineraryPresenter $presenter,
    ) {}

    /**
     * @return array<string, mixed>|null
     */
    public function for(User $user): ?array
    {
        $today = Carbon::parse(BookingReminders::today(), BookingReminders::TIMEZONE);
        $routes = $this->recordings->routesOf($user)
            ->has('stages')
            ->notEndedBy($user)
            ->withTotals()
            ->with([
                'user:id,name',
                'entries' => fn ($q) => $q->where('type', 'start')->where('user_id', $user->id),
            ])
            ->latest('itineraries.id')
            ->get();

        /** @var array{0: Itinerary, 1: Carbon}|null $upcoming */
        $upcoming = null;
        $undated = null;

        // As que já deviam estar a decorrer, da partida mais recente para a mais antiga.
        $departures = $routes
            ->map(fn (Itinerary $i) => [$i, $this->recordings->departure($i->entries->first()?->started_at, $i->starts_on)])
            ->sortByDesc(fn (array $pair) => $pair[1]?->getTimestamp() ?? 0);

        foreach ($departures as [$itinerary, $departure]) {
            if ($departure === null) {
                $undated ??= $itinerary;
            } elseif ($departure->gt($today)) {
                $upcoming = [$itinerary, $departure];
            } elseif ($ongoing = $this->ongoing($itinerary, $departure, $today, $user)) {
                return $ongoing;
            }
        }

        $next = $upcoming[0] ?? $undated;

        return $next === null ? null : $this->present(self::UPCOMING, $next, $next->stages()->with('track')->get(), 1);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function ongoing(Itinerary $itinerary, Carbon $departure, Carbon $today, User $user): ?array
    {
        $stages = $itinerary->stages()->with('track')->get();
        $made = collect($this->recordings->done($itinerary, $user))->keyBy('leg_id');
        $last = $stages->filter(fn (ItineraryTrack $l) => $made->get($l->id)['done'] ?? false)->max('day');
        $latest = collect([$departure->copy()->addDays($stages->count() - 1)->toDateString(), $made->max('date')])->filter()->max();

        if ($last === $stages->count() || $today->gt(Carbon::parse($latest, BookingReminders::TIMEZONE)->addDays(self::GRACE_DAYS))) {
            return null;
        }

        // Sem nada gravado vale o calendário; depois, o dia a seguir ao último feito.
        $day = $last === null
            ? min($stages->count(), (int) round($departure->diffInDays($today)) + 1)
            : $last + 1;

        return [
            ...$this->present(self::ONGOING, $itinerary, $stages, $day),
            // Hoje já se andou: o dia que se mostra é o de amanhã.
            'done_today' => $made->contains(fn (array $m) => $m['done'] && $m['date'] === $today->toDateString()),
            'done_m' => (float) $made->sum('distance_m'),
        ];
    }

    /**
     * @param  Collection<int, ItineraryTrack>  $stages
     * @return array<string, mixed>
     */
    private function present(string $phase, Itinerary $itinerary, Collection $stages, int $day): array
    {
        /** @var ItineraryTrack $leg */
        $leg = $stages->firstWhere('day', $day) ?? $stages->first();
        $nights = $itinerary->stops()->where('kind', StopKind::Sleep)->whereNotNull('itinerary_track_id')->orderBy('id')->get()->keyBy('itinerary_track_id');

        return [
            'phase' => $phase,
            'itinerary' => $this->presenter->listItem($itinerary),
            'started' => $itinerary->entries->isNotEmpty(),
            'day' => $leg->day,
            'leg' => [
                'id' => $leg->id,
                'name' => $leg->name ?? $leg->track->name,
                'distance_m' => $leg->track->distance_m,
                'elevation_gain_m' => $leg->track->elevation_gain_m,
            ],
            'sleep' => $nights->get($leg->id)?->name,
            // Na última noite já se chegou: essa não conta.
            'nights_missing' => $stages
                ->filter(fn (ItineraryTrack $l) => $l->day >= $leg->day && $l->day < $stages->count() && ! $nights->has($l->id))
                ->count(),
            'done_today' => false,
            'done_m' => 0.0,
        ];
    }
}
