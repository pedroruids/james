<?php

namespace App\Itineraries;

use App\Enums\StopKind;
use App\Models\Itinerary;
use App\Models\ItineraryStop;
use App\Models\ItineraryTrack;
use App\Models\Poi;
use App\Models\User;
use App\Pois\NearbyPlaces;
use App\Tracks\TrackParseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * O plano dos dias de uma rota: as paragens escolhidas e o que há perto de
 * cada etapa para escolher.
 */
class DayPlan
{
    public function __construct(
        private readonly StageAdjuster $adjuster,
        private readonly NearbyPlaces $places,
        private readonly StopPlacer $placer,
    ) {}

    /**
     * Paragens da rota, pela ordem em que aparecem no caminho.
     *
     * @return list<array<string, mixed>>
     */
    public function stops(Itinerary $itinerary): array
    {
        // Em 3857 a fração ao longo da linha é proporcional à distância no terreno.
        $stops = ItineraryStop::query()
            ->where('itinerary_stops.itinerary_id', $itinerary->id)
            ->withCoordinates()
            ->leftJoin('itinerary_tracks AS it', 'it.id', '=', 'itinerary_stops.itinerary_track_id')
            ->leftJoin('tracks AS t', 't.id', '=', 'it.track_id')
            ->selectRaw(<<<'SQL'
                ST_LineLocatePoint(
                    ST_Transform(ST_Force2D(t.geom), 3857), ST_Transform(itinerary_stops.location, 3857)
                ) * t.distance_m AS at_m,
                ST_Distance(ST_Force2D(t.geom)::geography, itinerary_stops.location::geography) AS away_m,
                t.distance_m AS leg_m
                SQL)
            ->with('poi.category')
            ->orderByRaw('it.position NULLS LAST, at_m NULLS LAST, itinerary_stops.id')
            ->get();

        return array_values($stops->map(fn (ItineraryStop $stop) => [
            'id' => $stop->id,
            'leg_id' => $stop->itinerary_track_id,
            'kind' => $stop->kind->value,
            'name' => $stop->name,
            'note' => $stop->note,
            'booking' => $stop->booking,
            'remind_on' => $stop->remind_on?->toDateString(),
            'lat' => self::number($stop, 'lat'),
            'lon' => self::number($stop, 'lon'),
            'at_m' => self::number($stop, 'at_m'),
            'away_m' => self::number($stop, 'away_m'),
            // Quanto falta para o fim do dia: diz se convém acabar a etapa ali.
            'to_end_m' => self::number($stop, 'at_m') === null
                ? null
                : max(0.0, (float) $stop->getAttribute('leg_m') - (float) $stop->getAttribute('at_m')),
            'poi' => $stop->poi ? [
                'id' => $stop->poi->id,
                'category' => $stop->poi->category->name,
                'phone' => $stop->poi->phone,
                'website' => $stop->poi->website,
            ] : null,
        ])->all());
    }

    /**
     * Sítios perto da etapa, pela ordem em que se passa por eles.
     *
     * @return list<array<string, mixed>>
     */
    public function nearby(Itinerary $itinerary, ItineraryTrack $leg, ?User $viewer): array
    {
        return $this->places->along($leg->track_id, $viewer, $itinerary->source_itinerary_id);
    }

    /**
     * Junta uma paragem: um sítio do james (`poi_id`) ou um nome, com ou sem
     * local. Sem dia (`leg_id`), fica no que passar mais perto.
     *
     * @param  array<string, mixed>  $data  leg_id, kind, poi_id, name, lat, lon, note, booking, remind_on
     *
     * @throws ValidationException
     */
    public function add(User $user, Itinerary $itinerary, array $data): void
    {
        $leg = $data['leg_id'] === null ? null : ($itinerary->stages()->whereKey((int) $data['leg_id'])->first()
            ?? throw ValidationException::withMessages(['leg_id' => 'Escolhe um dia desta rota.']));
        $kind = StopKind::from($data['kind']);
        $stop = new ItineraryStop([
            'itinerary_track_id' => $leg?->id,
            'kind' => $kind,
            'name' => $data['name'] ?? '',
            'note' => $data['note'] ?? null,
            // Dormir pede quase sempre reserva; comer e visitar, só se a pessoa disser.
            'booking' => array_key_exists('booking', $data)
                ? $data['booking']
                : ($kind === StopKind::Sleep ? ItineraryStop::BOOKING_TODO : null),
            'remind_on' => $data['remind_on'] ?? null,
        ]);

        if (isset($data['poi_id'])) {
            $poi = Poi::query()->visibleTo($user)->withCoordinates()->whereKey((int) $data['poi_id'])->first()
                ?? throw ValidationException::withMessages(['poi_id' => 'Esse sítio já não existe.']);

            if ($itinerary->stops()->where('kind', $kind)->where('poi_id', $poi->id)
                ->when($leg, fn ($q) => $q->where('itinerary_track_id', $leg?->id))->exists()) {
                return;
            }

            $stop->fill(['poi_id' => $poi->id, 'name' => $poi->name]);
            $stop->setLocation((float) $poi->getAttribute('lat'), (float) $poi->getAttribute('lon'));
        } elseif (isset($data['lat'], $data['lon'])) {
            $stop->setLocation((float) $data['lat'], (float) $data['lon']);
        }

        $itinerary->stops()->save($stop);

        if ($leg === null) {
            $this->placer->place($itinerary, $stop);
        }
    }

    /**
     * Noites escolhidas ao ajustar as etapas ("durmo aqui"): entram no plano,
     * por reservar. Uma dormida já reservada não se troca.
     *
     * @param  array<int, int|null>  $poiIds  fim do dia (a partir de 0) => POI
     */
    public function sleepAtEnds(Itinerary $itinerary, array $poiIds, User $user): void
    {
        $stages = $itinerary->stages()->get()->values();

        foreach ($poiIds as $index => $poiId) {
            $leg = $stages[$index] ?? null;
            $poi = $poiId === null ? null : Poi::query()->visibleTo($user)->withCoordinates()->find($poiId);

            if ($leg === null || $poi === null) {
                continue;
            }

            $stop = $itinerary->stops()
                ->where('kind', StopKind::Sleep)
                ->where('itinerary_track_id', $leg->id)
                ->first();

            if ($stop?->booking === ItineraryStop::BOOKING_DONE || $stop?->poi_id === $poi->id) {
                continue;
            }

            $stop ??= new ItineraryStop(['kind' => StopKind::Sleep, 'booking' => ItineraryStop::BOOKING_TODO]);
            $stop->fill(['itinerary_track_id' => $leg->id, 'poi_id' => $poi->id, 'name' => $poi->name]);
            $stop->setLocation((float) $poi->getAttribute('lat'), (float) $poi->getAttribute('lon'));
            $itinerary->stops()->save($stop);
        }
    }

    /**
     * Muda o fim do dia para onde se vai dormir.
     *
     * @throws TrackParseException
     */
    public function endDayAt(User $user, Itinerary $itinerary, ItineraryStop $stop): void
    {
        $line = $this->adjuster->line($itinerary);
        $current = $this->adjuster->current($line);
        $day = array_search($stop->itinerary_track_id, array_map(fn (array $p) => $p['leg']->id, $line->pieces), true);

        if ($day === false || ! isset($current['cuts'][$day])) {
            throw new TrackParseException('Este é o último dia: a rota acaba onde está.');
        }

        // O sítio pode ficar antes do fim deste dia ou já no seguinte.
        $best = null;
        foreach ([$day, $day + 1] as $i) {
            $piece = $line->pieces[$i];
            $row = DB::selectOne(<<<'SQL'
                SELECT ST_LineLocatePoint(ST_Force2D(t.geom), s.location) AS f,
                    ST_Distance(ST_Force2D(t.geom)::geography, s.location::geography) AS away
                FROM tracks t, itinerary_stops s WHERE t.id = ? AND s.id = ?
                SQL, [$piece['track']->id, $stop->id]);

            if ($row?->f !== null && ($best === null || $row->away < $best['away'])) {
                $best = [
                    'away' => (float) $row->away,
                    'distance_m' => round($piece['start'] + $piece['profile']->distanceAtFraction((float) $row->f), 1),
                ];
            }
        }

        if ($best === null || $best['away'] > StagePlanner::LODGING_CORRIDOR_M) {
            throw new TrackParseException('Este sítio fica longe do trilho: o dia não pode acabar lá.');
        }

        $cuts = array_map(fn (array $c) => ['distance_m' => $c['distance_m'], 'name' => $c['name']], $current['cuts']);
        $cuts[$day] = ['distance_m' => $best['distance_m'], 'name' => mb_substr($stop->name, 0, StagePlanner::MAX_NAME)];

        $this->adjuster->adjust($user, $itinerary, $line->version(), $cuts, $current['start'], $current['end']);
    }

    private static function number(ItineraryStop $stop, string $attribute): ?float
    {
        $value = $stop->getAttribute($attribute);

        return $value === null ? null : (float) $value;
    }
}
