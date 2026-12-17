<?php

namespace App\Itineraries;

use App\Enums\FeedVisibility;
use App\Enums\ItineraryVisibility;
use App\Models\Itinerary;
use App\Models\ItineraryEntry;
use App\Models\ItineraryMember;
use App\Models\ItineraryTrack;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Feed das rotas de um utilizador: as suas (`mine`), as partilhadas com ele
 * (`shared`) e as públicas com feed aberto (`public`). Usado pela página do
 * feed e pelo dashboard.
 */
class RoutesFeed
{
    public const SOURCES = ['mine', 'shared', 'public'];

    public function __construct(private readonly ItineraryPresenter $presenter) {}

    /**
     * Rotas cujo feed o utilizador vê, de uma origem ou de todas.
     *
     * @return Builder<Itinerary>
     */
    public function itineraries(User $user, ?string $source = null): Builder
    {
        $memberOf = $this->memberOf($user);
        $query = Itinerary::query();

        $mine = fn (Builder $q) => $q->where('itineraries.user_id', $user->id);
        $shared = fn (Builder $q) => $q->whereIn('itineraries.id', $memberOf);
        $public = fn (Builder $q) => $q
            ->where('itineraries.visibility', ItineraryVisibility::Public->value)
            ->where('itineraries.feed_visibility', FeedVisibility::Route->value)
            ->where('itineraries.user_id', '!=', $user->id)
            ->whereNotIn('itineraries.id', $memberOf);

        return match ($source) {
            'mine' => $query->where($mine),
            'shared' => $query->where($shared),
            'public' => $query->where($public),
            default => $query->where(fn (Builder $q) => $q->where($mine)->orWhere($shared)->orWhere($public)),
        };
    }

    /**
     * Entradas dos feeds visíveis, mais recentes primeiro.
     *
     * @return Builder<ItineraryEntry>
     */
    public function entries(User $user, ?Itinerary $itinerary = null, ?string $source = null): Builder
    {
        $query = ItineraryEntry::query()
            ->withCoordinates()
            ->withInteractions($user)
            ->with(['user:id,name', 'poi.category', 'leg', 'itinerary:id,slug,name,user_id,visibility,feed_visibility'])
            ->latest()
            ->latest('id');

        return $itinerary
            ? $query->where('itinerary_id', $itinerary->id)
            : $query->whereIn('itinerary_id', $this->itineraries($user, $source)->select('itineraries.id'));
    }

    /**
     * Origem de uma rota para o utilizador.
     *
     * @param  list<int>  $memberIds  ids das rotas em que é convidado
     */
    public function sourceOf(Itinerary $itinerary, User $user, array $memberIds): string
    {
        return match (true) {
            $itinerary->user_id === $user->id => 'mine',
            in_array($itinerary->id, $memberIds, true) => 'shared',
            default => 'public',
        };
    }

    /**
     * @return list<int>
     */
    public function memberIds(User $user): array
    {
        return array_values(array_map('intval', $this->memberOf($user)->pluck('itinerary_id')->all()));
    }

    /**
     * Uma entrada pronta para a página, com a rota e a origem.
     *
     * @param  list<int>  $memberIds
     * @return array<string, mixed>
     */
    public function present(ItineraryEntry $entry, User $user, array $memberIds): array
    {
        return [
            ...$this->presenter->entry($entry, $this->legLabel($entry->leg), $user),
            'source' => $this->sourceOf($entry->itinerary, $user, $memberIds),
            'itinerary' => ['slug' => $entry->itinerary->slug, 'name' => $entry->itinerary->name],
        ];
    }

    private function legLabel(?ItineraryTrack $leg): ?string
    {
        if ($leg === null) {
            return null;
        }

        return $leg->kind === ItineraryTrack::KIND_STAGE ? 'Dia '.$leg->day : 'Variante';
    }

    private function memberOf(User $user): QueryBuilder
    {
        return ItineraryMember::query()->select('itinerary_id')->where('user_id', $user->id)->toBase();
    }
}
