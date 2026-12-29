<?php

namespace App\Itineraries;

use App\Enums\MemberRole;
use App\Enums\StopKind;
use App\Models\Itinerary;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * A rota que interessa a seguir a uma pessoa: a que está a decorrer ou a
 * próxima com data; sem nenhuma, a última que ela mexeu e ainda não começou.
 */
class NextRoute
{
    /** Simplificação (graus, ~50 m) da linha no mapa pequeno. */
    private const TOLERANCE = 0.0005;

    public function __construct(
        private readonly ItineraryPresenter $presenter,
        private readonly RouteHeader $header,
    ) {}

    /**
     * @return array<string, mixed>|null
     */
    public function for(User $user): ?array
    {
        $itinerary = $this->dated($user) ?? $this->undated($user);

        if ($itinerary === null) {
            return null;
        }

        $legs = $itinerary->legs()->get();
        $stages = $this->presenter->stages($itinerary, $legs, self::TOLERANCE);

        return [
            ...$this->presenter->summary($itinerary),
            ...$stages,
            'phase' => $this->header->phase($itinerary, $user, $stages['totals']['stages']),
            'can_edit' => $user->can('update', $itinerary),
            // Só quando há noites pelo caminho.
            'without_bed' => $stages['totals']['stages'] > 1
                ? $itinerary->stages()
                    ->whereNotIn('id', $itinerary->stops()
                        ->where('kind', StopKind::Sleep->value)
                        ->whereNotNull('itinerary_track_id')
                        ->select('itinerary_track_id'))
                    ->count()
                : 0,
        ];
    }

    private function dated(User $user): ?Itinerary
    {
        // O último dia é a partida mais o número de etapas, menos um.
        return $this->doneBy($user)
            ->whereNotNull('starts_on')
            ->whereRaw(<<<'SQL'
                starts_on + (
                    SELECT COUNT(*)::int FROM itinerary_tracks it
                    WHERE it.itinerary_id = itineraries.id AND it.kind = 'stage'
                ) > ?::date
                SQL, [BookingReminders::today()])
            ->orderBy('starts_on')
            ->orderBy('id')
            ->first();
    }

    private function undated(User $user): ?Itinerary
    {
        return $this->doneBy($user)
            ->whereNull('starts_on')
            ->whereDoesntHave('entries', fn (Builder $q) => $q->where('type', 'start')->where('user_id', $user->id))
            ->latest('updated_at')
            ->latest('id')
            ->first();
    }

    /**
     * As rotas que a pessoa faz e ainda não terminou: as dela e aquelas em que é companheira.
     *
     * @return Builder<Itinerary>
     */
    private function doneBy(User $user): Builder
    {
        return Itinerary::query()
            ->withoutOfficial()
            ->notEndedBy($user)
            ->has('stages')
            ->where(fn (Builder $q) => $q
                ->where('itineraries.user_id', $user->id)
                ->orWhereHas('members', fn (Builder $m) => $m
                    ->where('user_id', $user->id)
                    ->where('role', MemberRole::Companion->value)));
    }
}
