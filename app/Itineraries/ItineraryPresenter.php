<?php

namespace App\Itineraries;

use App\Enums\MemberRole;
use App\Models\Itinerary;
use App\Models\ItineraryEntry;
use App\Models\ItineraryEntryComment;
use App\Models\ItineraryInvite;
use App\Models\ItineraryMember;
use App\Models\ItineraryTrack;
use App\Models\Track;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;

/**
 * Prepara uma rota (tracks, totais, feed, POIs à volta) para as páginas e a API.
 */
class ItineraryPresenter
{
    /** Simplificação das linhas (graus, ~5 m): mantém a forma e a altimetria. */
    private const TOLERANCE = 0.00005;

    /**
     * @return array<string, mixed>
     */
    public function summary(Itinerary $itinerary): array
    {
        return [
            'id' => $itinerary->id,
            'slug' => $itinerary->slug,
            'name' => $itinerary->name,
            'description' => $itinerary->description,
            'activity_type' => $itinerary->activity_type->value,
            'activity_label' => $itinerary->activity_type->label(),
            'visibility' => $itinerary->visibility->value,
            'feed_visibility' => $itinerary->feed_visibility->value,
            'user' => $itinerary->relationLoaded('user')
                ? ['id' => $itinerary->user->id, 'name' => $itinerary->user->name]
                : null,
            'starts_on' => $itinerary->starts_on?->toDateString(),
            'created_at' => $itinerary->created_at?->toIso8601String(),
        ];
    }

    /**
     * Resumo com os totais de `Itinerary::withTotals()`, para listas.
     *
     * @return array<string, mixed>
     */
    public function listItem(Itinerary $itinerary): array
    {
        return [
            ...$this->summary($itinerary),
            'stages_count' => (int) $itinerary->getAttribute('stages_count'),
            'optional_count' => (int) $itinerary->getAttribute('optional_count'),
            'distance_m' => (float) $itinerary->getAttribute('distance_m'),
            // Só nas listas que pedem `withCount('seals')`.
            ...($itinerary->getAttribute('seals_count') !== null
                ? ['seals_count' => (int) $itinerary->getAttribute('seals_count')]
                : []),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function full(Itinerary $itinerary, ?User $viewer = null): array
    {
        $canViewFeed = Gate::forUser($viewer)->allows('viewFeed', $itinerary);

        $itinerary->loadMissing('user:id,name');
        $legs = $itinerary->legs()->get();

        return [
            ...$this->summary($itinerary),
            ...$this->stages($itinerary, $legs),
            'feed_hidden' => ! $canViewFeed,
            'entries' => $canViewFeed ? $this->entries($itinerary, $this->labels($legs), $viewer) : [],
            'poi_groups' => $this->poiGroups($itinerary),
        ];
    }

    /**
     * Totais e tracks da rota, com a geometria (sem feed nem POIs).
     *
     * @param  Collection<int, ItineraryTrack>|null  $legs
     * @param  float  $tolerance  simplificação das linhas, em graus
     * @return array{totals: array<string, mixed>, legs: list<array<string, mixed>>}
     */
    public function stages(Itinerary $itinerary, ?Collection $legs = null, float $tolerance = self::TOLERANCE): array
    {
        $legs ??= $itinerary->legs()->get();
        $tracks = Track::query()
            ->whereIn('id', $legs->pluck('track_id'))
            ->withGeoJson($tolerance)
            ->get()
            ->keyBy('id');

        $labels = $this->labels($legs);
        $stages = $legs->where('kind', ItineraryTrack::KIND_STAGE);

        return [
            'totals' => [
                'stages' => $stages->count(),
                'optional' => $legs->count() - $stages->count(),
                'distance_m' => round($stages->sum(fn (ItineraryTrack $l) => $tracks[$l->track_id]->distance_m ?? 0), 1),
                'elevation_gain_m' => round($stages->sum(fn (ItineraryTrack $l) => $tracks[$l->track_id]->elevation_gain_m ?? 0)),
            ],
            'legs' => array_values($legs->map(function (ItineraryTrack $leg) use ($tracks, $labels) {
                /** @var Track $track */
                $track = $tracks[$leg->track_id];

                return [
                    'id' => $leg->id,
                    'kind' => $leg->kind,
                    'position' => $leg->position,
                    'day' => $leg->day,
                    'label' => $labels[$leg->id],
                    'name' => $leg->name ?? $track->name,
                    'alternative_to_id' => $leg->alternative_to_id,
                    'alternative_to_label' => $leg->alternative_to_id ? ($labels[$leg->alternative_to_id] ?? null) : null,
                    'track' => [
                        'id' => $track->id,
                        'name' => $track->name,
                        'distance_m' => $track->distance_m,
                        'elevation_gain_m' => $track->elevation_gain_m,
                        'elevation_loss_m' => $track->elevation_loss_m,
                        'max_elevation_m' => $track->max_elevation_m,
                        'bbox' => $track->bbox(),
                        'geometry' => $track->geoJsonGeometry(),
                    ],
                ];
            })->all()),
        ];
    }

    /**
     * "Dia 1", "Dia 2"... para etapas e "Variante 1", "Variante 2"... para opcionais.
     *
     * @param  Collection<int, ItineraryTrack>  $legs
     * @return array<int, string>
     */
    public function labels(Collection $legs): array
    {
        $labels = [];
        $optional = 0;

        foreach ($legs as $leg) {
            $labels[$leg->id] = $leg->kind === ItineraryTrack::KIND_STAGE
                ? 'Dia '.$leg->day
                : 'Variante '.++$optional;
        }

        return $labels;
    }

    /**
     * Partilha da rota, para o dono: link (rotas por link), convidados e links de convite.
     *
     * @return array<string, mixed>
     */
    public function sharing(Itinerary $itinerary): array
    {
        return [
            'share_url' => $itinerary->share_token
                ? URL::route('itineraries.show', ['itinerary' => $itinerary, 'chave' => $itinerary->share_token])
                : null,
            'members' => $itinerary->members()->with('user:id,name,email')->oldest()->get()
                ->map(fn (ItineraryMember $m) => [
                    'id' => $m->id,
                    'role' => $m->role->value,
                    'user' => ['id' => $m->user->id, 'name' => $m->user->name, 'email' => $m->user->email],
                ])->values()->all(),
            'invites' => $itinerary->invites()->oldest()->get()
                ->map(fn (ItineraryInvite $i) => [
                    'id' => $i->id,
                    'role' => $i->role->value,
                    'uses' => $i->uses,
                    'url' => URL::route('itineraries.invites.accept', $i),
                ])->values()->all(),
        ];
    }

    /**
     * Quem faz a rota (o dono e os companheiros) e quando cada um começou e terminou. Só
     * para o dono e os convidados; `null` para os outros.
     *
     * @return list<array{user: array{id: int, name: string}, owner: bool, entry_id: int|null, started_at: string|null, end_id: int|null, ended_at: string|null, end_reason: string|null}>|null
     */
    public function crew(Itinerary $itinerary, ?User $viewer): ?array
    {
        if ($itinerary->caminho_id !== null || ! Gate::forUser($viewer)->allows('viewPlan', $itinerary)) {
            return null;
        }

        $itinerary->loadMissing('user:id,name');
        $starts = $itinerary->entries()->where('type', ItineraryEntry::TYPE_START)->get()->keyBy('user_id');
        $ends = $itinerary->entries()->where('type', ItineraryEntry::TYPE_END)->get()->keyBy('user_id');

        $row = fn (User $user, bool $owner) => [
            'user' => ['id' => $user->id, 'name' => $user->name],
            'owner' => $owner,
            'entry_id' => $starts->get($user->id)?->id,
            'started_at' => $starts->get($user->id)?->started_at?->toIso8601String(),
            'end_id' => $ends->get($user->id)?->id,
            'ended_at' => $ends->get($user->id)?->ended_at?->toIso8601String(),
            'end_reason' => $ends->get($user->id)?->body,
        ];

        return [
            $row($itinerary->user, true),
            ...array_values($itinerary->members()
                ->where('role', MemberRole::Companion->value)
                ->with('user:id,name')
                ->oldest()
                ->oldest('id')
                ->get()
                ->map(fn (ItineraryMember $m) => $row($m->user, false))
                ->all()),
        ];
    }

    /**
     * Entrada para a app móvel. As versões já instaladas não conhecem os
     * tipos `start` e `end` e parariam: recebem uma nota, e as novas olham para
     * `started_at` e `ended_at`.
     *
     * @param  array<string, mixed>  $entry
     * @return array<string, mixed>
     */
    public static function forApp(array $entry): array
    {
        return in_array($entry['type'], ItineraryEntry::INSIDER_TYPES, true) ? [...$entry, 'type' => ItineraryEntry::TYPE_NOTE] : $entry;
    }

    /**
     * Uma entrada do feed. `$label` é o dia ou variante, quando se sabe.
     *
     * @return array<string, mixed>
     */
    public function entry(ItineraryEntry $entry, ?string $label, ?User $viewer): array
    {
        $canInteract = $viewer !== null && $viewer->can('interact', $entry);
        $track = $entry->track_id ? $entry->track : null;

        return [
            'id' => $entry->id,
            'type' => $entry->type,
            'title' => $entry->title,
            'body' => $entry->body,
            'started_at' => $entry->started_at?->toIso8601String(),
            'ended_at' => $entry->ended_at?->toIso8601String(),
            'leg_id' => $entry->itinerary_track_id,
            'leg_label' => $label,
            'lat' => $entry->getAttribute('lat') !== null ? (float) $entry->getAttribute('lat') : null,
            'lon' => $entry->getAttribute('lon') !== null ? (float) $entry->getAttribute('lon') : null,
            'poi' => $entry->poi ? [
                'id' => $entry->poi->id,
                'name' => $entry->poi->name,
                'category' => $entry->poi->category->name,
                'status' => $entry->poi->status,
            ] : null,
            'photo_url' => $entry->photo_path
                ? URL::route('itinerary-entries.photo', $entry)
                : null,
            // Trilho carregado: os carimbos são os do próprio trilho.
            'track' => $track ? $this->entryTrack($track) : null,
            'user' => ['id' => $entry->user->id, 'name' => $entry->user->name],
            'can_delete' => $viewer !== null && $viewer->can('delete', $entry),
            'can_interact' => $canInteract,
            'seals' => ($track ?? $entry)->sealSummary($viewer),
            'can_seal' => $canInteract && $viewer->id !== $entry->user_id,
            'comments' => $entry->relationLoaded('comments')
                ? $entry->comments->map(fn (ItineraryEntryComment $c) => [
                    'id' => $c->id,
                    'body' => $c->body,
                    'user' => ['id' => $c->user->id, 'name' => $c->user->name],
                    'seals' => $c->sealSummary($viewer),
                    // Mesma regra da policy, sem voltar a carregar a entrada.
                    'can_seal' => $canInteract && $viewer->id !== $c->user_id,
                    'can_delete' => $viewer !== null && (
                        $viewer->id === $c->user_id || $viewer->is_admin || $entry->isOwnedBy($viewer)
                    ),
                    'created_at' => $c->created_at?->toIso8601String(),
                ])->values()->all()
                : [],
            'created_at' => $entry->created_at?->toIso8601String(),
        ];
    }

    /**
     * O trilho de uma entrada `track`: números e o desenho simplificado.
     *
     * @return array<string, mixed>
     */
    private function entryTrack(Track $track): array
    {
        return [
            'id' => $track->id,
            'name' => $track->name,
            'activity_type' => $track->activity_type->value,
            'activity_label' => $track->activity_type->label(),
            'visibility' => $track->visibility->value,
            'distance_m' => $track->distance_m,
            'elevation_gain_m' => $track->elevation_gain_m,
            'duration_s' => $track->duration_s,
            'geometry' => $track->geoJsonGeometry(),
        ];
    }

    /**
     * @param  array<int, string>  $labels
     * @return list<array<string, mixed>>
     */
    private function entries(Itinerary $itinerary, array $labels, ?User $viewer): array
    {
        return array_values(ItineraryEntry::query()
            ->where('itinerary_id', $itinerary->id)
            ->withCoordinates()
            ->withInteractions($viewer)
            ->seenBy($viewer)
            ->with(['user:id,name', 'poi.category'])
            ->latest()
            ->latest('id')
            ->get()
            ->each(fn (ItineraryEntry $entry) => $entry->setRelation('itinerary', $itinerary))
            ->map(fn (ItineraryEntry $entry) => $this->entry(
                $entry,
                $entry->itinerary_track_id ? ($labels[$entry->itinerary_track_id] ?? null) : null,
                $viewer,
            ))
            ->all());
    }

    /**
     * POIs aprovados a menos de `james.poi_corridor_m` metros de cada track,
     * contados por grupo (dormir, comer, ver, serviços).
     *
     * @return array<int, array<string, int>>
     */
    private function poiGroups(Itinerary $itinerary): array
    {
        $meters = (int) config('james.poi_corridor_m');

        // Comparar cada POI com a linha inteira (milhares de pontos) demorava dezenas de
        // segundos. Em pedaços curtos, o índice de `pois.location` escolhe os candidatos
        // (caixa em graus, com folga) e a distância exata só se calcula para esses.
        $rows = DB::select(
            <<<'SQL'
                WITH pieces AS MATERIALIZED (
                    SELECT it.id AS leg_id, ST_Subdivide(ST_Force2D(t.geom), 64) AS geom
                    FROM itinerary_tracks it
                    JOIN tracks t ON t.id = it.track_id
                    WHERE it.itinerary_id = ?
                ), areas AS MATERIALIZED (
                    SELECT leg_id, geom::geography AS geog, ST_Expand(
                        geom,
                        ? / (110000 * cos(radians(LEAST(89, GREATEST(abs(ST_YMin(geom)), abs(ST_YMax(geom))) + 0.1)))),
                        ? / 110000.0
                    ) AS box
                    FROM pieces
                )
                SELECT a.leg_id, pc."group" AS grp, COUNT(DISTINCT p.id) AS total
                FROM areas a
                JOIN pois p ON p.status = 'approved'
                    AND p.location && a.box
                    AND ST_DWithin(p.location::geography, a.geog, ?)
                JOIN poi_categories pc ON pc.id = p.poi_category_id
                GROUP BY a.leg_id, pc."group"
                SQL,
            [$itinerary->id, $meters, $meters, $meters],
        );

        $groups = [];
        foreach ($rows as $row) {
            $groups[(int) $row->leg_id][(string) $row->grp] = (int) $row->total;
        }

        return $groups;
    }
}
