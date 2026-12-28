<?php

namespace App\Itineraries;

use App\Enums\MemberRole;
use App\Enums\Visibility;
use App\Models\Itinerary;
use App\Models\ItineraryEntry;
use App\Models\ItineraryMember;
use App\Models\ItineraryRecording;
use App\Models\ItineraryTrack;
use App\Models\Track;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Liga o que se gravou ao dia da rota, diz que dias estão feitos e adivinha a
 * que dia pertence um GPX.
 */
class RouteRecordings
{
    /** Um dia está feito com esta parte da distância planeada. */
    public const DONE_SHARE = 0.5;

    /** Parte da etapa que tem de estar perto do trilho para a sugerir. */
    private const MATCH_SHARE = 0.4;

    /** Distância (m) a que um ponto da etapa conta como percorrido. */
    private const MATCH_M = 200;

    private const MAX_MATCHES = 5;

    /**
     * O dia de uma rota onde a pessoa pode guardar o que fez.
     *
     * @throws ValidationException
     */
    public function leg(User $user, string $slug, int $legId): ItineraryTrack
    {
        $itinerary = Itinerary::query()->where('slug', $slug)->first();

        if ($itinerary === null || ! Gate::forUser($user)->allows('start', $itinerary)) {
            throw ValidationException::withMessages(['itinerary' => 'Já não fazes parte desta rota.']);
        }

        $leg = $itinerary->legs()->whereKey($legId)->first()
            ?? throw ValidationException::withMessages(['leg_id' => 'Esse dia já não existe na rota. Escolhe outro.']);

        return $leg->setRelation('itinerary', $itinerary);
    }

    public function link(Track $track, ItineraryTrack $leg): ItineraryRecording
    {
        $recording = ItineraryRecording::query()->firstOrNew(['track_id' => $track->id]);
        $recording->track_id = $track->id;
        $recording->fill(['itinerary_id' => $leg->itinerary_id, 'itinerary_track_id' => $leg->id])->save();

        // Um trilho privado passa a ver-se na rota: a entrada solta só repetia.
        if ($track->visibility === Visibility::Private) {
            ItineraryEntry::query()->where('track_id', $track->id)->get()->each->delete();
        }

        return $recording;
    }

    /**
     * O que está feito em cada dia: o da própria pessoa, se faz a rota, ou o do
     * dono, para quem acompanha. Só números; os trilhos só vão para o autor.
     *
     * @return list<array{leg_id: int, done: bool, distance_m: float, elevation_gain_m: float, duration_s: int, date: string|null, track_ids: list<int>}>
     */
    public function done(Itinerary $itinerary, ?User $viewer): array
    {
        if ($viewer === null || $itinerary->caminho_id !== null || ! Gate::forUser($viewer)->allows('viewPlan', $itinerary)) {
            return [];
        }

        $personId = Gate::forUser($viewer)->allows('start', $itinerary) ? $viewer->id : $itinerary->user_id;

        $rows = ItineraryRecording::query()
            ->join('tracks', 'tracks.id', '=', 'itinerary_recordings.track_id')
            ->join('itinerary_tracks AS it', 'it.id', '=', 'itinerary_recordings.itinerary_track_id')
            ->join('tracks AS planned', 'planned.id', '=', 'it.track_id')
            ->where('itinerary_recordings.itinerary_id', $itinerary->id)
            ->where('tracks.user_id', $personId)
            ->orderBy('it.position')
            ->orderBy('tracks.started_at')
            ->toBase()
            ->get([
                'it.id AS leg_id', 'tracks.id AS track_id', 'tracks.distance_m', 'tracks.elevation_gain_m',
                'tracks.duration_s', 'tracks.started_at', 'tracks.created_at', 'planned.distance_m AS planned_m',
            ]);

        return array_values($rows->groupBy('leg_id')->map(fn ($parts, $legId) => [
            'leg_id' => (int) $legId,
            'done' => (float) $parts->sum('distance_m') >= self::DONE_SHARE * (float) $parts->first()->planned_m,
            'distance_m' => round((float) $parts->sum('distance_m'), 1),
            'elevation_gain_m' => round((float) $parts->sum('elevation_gain_m')),
            'duration_s' => (int) $parts->sum('duration_s'),
            'date' => Carbon::parse($parts->last()->started_at ?? $parts->last()->created_at, 'UTC')
                ->setTimezone(BookingReminders::TIMEZONE)->toDateString(),
            'track_ids' => $personId === $viewer->id
                ? array_values($parts->map(fn (object $p) => (int) $p->track_id)->all())
                : [],
        ])->all());
    }

    /**
     * Rotas que a pessoa faz: as suas e aquelas em que é companheira.
     *
     * @return Builder<Itinerary>
     */
    public function routesOf(User $user): Builder
    {
        return Itinerary::query()->withoutOfficial()->where(fn (Builder $q) => $q
            ->where('itineraries.user_id', $user->id)
            ->orWhereIn('itineraries.id', ItineraryMember::query()->select('itinerary_id')
                ->where('user_id', $user->id)->where('role', MemberRole::Companion->value)));
    }

    /**
     * Dias das minhas rotas por onde este trilho passa: primeiro os da mesma
     * data, depois os que ficaram mais bem cobertos.
     *
     * @return list<array<string, mixed>>
     */
    public function matches(Track $track, User $user): array
    {
        $ids = $this->routesOf($user)->pluck('itineraries.id');
        if ($ids->isEmpty()) {
            return [];
        }

        // 41 pontos ao longo de cada etapa: quantos ficaram perto do que se fez.
        // Em 3857 as distâncias vêm esticadas por 1/cos(latitude).
        $marks = implode(',', array_fill(0, $ids->count(), '?'));
        $rows = DB::select(<<<SQL
            WITH made AS MATERIALIZED (
                SELECT line, cos(radians(lat)) AS scale, lat FROM (
                    SELECT ST_Transform(ST_Simplify(ST_Force2D(geom), 0.0001), 3857) AS line, ST_Y(ST_StartPoint(geom)) AS lat
                    FROM tracks WHERE id = ?
                ) m
            ), pieces AS MATERIALIZED (
                SELECT ST_Subdivide(line, 64) AS piece FROM made
            ), stages AS MATERIALIZED (
                SELECT it.id, it.itinerary_id, it.day, it.name, t.name AS track_name, t.distance_m, t.geom
                FROM itinerary_tracks it JOIN tracks t ON t.id = it.track_id
                WHERE it.kind = 'stage' AND it.itinerary_id IN ({$marks})
                    AND t.geom && ST_Expand((SELECT geom FROM tracks WHERE id = ?), 0.01)
            ), points AS (
                SELECT s.id, ST_Transform(ST_LineInterpolatePoint(ST_Force2D(s.geom), n / 40.0), 3857) AS p
                FROM stages s CROSS JOIN generate_series(0, 40) n
                WHERE ST_Length(ST_Force2D(s.geom)) > 0
            ), shares AS (
                SELECT points.id, AVG(CASE WHEN EXISTS (
                    SELECT 1 FROM pieces WHERE ST_DWithin(piece, points.p, ? / made.scale)
                ) THEN 1.0 ELSE 0.0 END) AS share
                FROM points CROSS JOIN made GROUP BY points.id
            )
            SELECT s.id, s.day, COALESCE(s.name, s.track_name) AS leg_name, s.distance_m, shares.share,
                i.slug, i.name, i.activity_type, i.starts_on, start.started_at
            FROM shares
            JOIN stages s ON s.id = shares.id
            JOIN itineraries i ON i.id = s.itinerary_id
            LEFT JOIN itinerary_entries start ON start.itinerary_id = i.id AND start.type = 'start' AND start.user_id = ?
            WHERE shares.share >= ?
            SQL, [$track->id, ...$ids->all(), $track->id, self::MATCH_M, $user->id, self::MATCH_SHARE]);

        $made = ($track->started_at ?? $track->created_at)?->copy()->setTimezone(BookingReminders::TIMEZONE)->toDateString();

        return array_values(collect(array_map(fn (object $row) => (array) $row, array_values($rows)))->map(function (array $row) use ($made) {
            $departure = $this->departure($row['started_at'], $row['starts_on']);

            return [
                'itinerary' => ['slug' => (string) $row['slug'], 'name' => (string) $row['name'], 'activity_type' => (string) $row['activity_type']],
                'leg_id' => (int) $row['id'],
                'day' => (int) $row['day'],
                'leg_name' => (string) $row['leg_name'],
                'distance_m' => (float) $row['distance_m'],
                'share' => round((float) $row['share'], 2),
                'same_date' => $departure !== null && $departure->addDays((int) $row['day'] - 1)->toDateString() === $made,
            ];
        })->sortBy([['same_date', 'desc'], ['share', 'desc'], ['day', 'asc']])->take(self::MAX_MATCHES)->all());
    }

    /** O primeiro dia da rota: quando se partiu ou, antes disso, quando se conta partir. */
    public function departure(mixed $startedAt, mixed $startsOn): ?Carbon
    {
        return match (true) {
            $startedAt !== null => Carbon::parse($startedAt, 'UTC')->setTimezone(BookingReminders::TIMEZONE)->startOfDay(),
            $startsOn !== null => Carbon::parse(Carbon::parse($startsOn)->toDateString(), BookingReminders::TIMEZONE)->startOfDay(),
            default => null,
        };
    }
}
