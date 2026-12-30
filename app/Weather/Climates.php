<?php

namespace App\Weather;

use App\Models\Caminho;
use App\Models\Climate;
use App\Models\Itinerary;
use App\Models\ItineraryTrack;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;

/**
 * O tempo habitual de cada mês nos Caminhos e nas GR, em três sítios: o início, o ponto
 * mais alto e o fim. Vem de dez anos de dados (ERA5, pelo Open-Meteo) e calcula-se uma vez.
 *
 * @phpstan-import-type Month from Climate
 *
 * @phpstan-type Place array{name: string, lat: float, lon: float, elevation: float|null}
 */
class Climates
{
    private const FROM = 2016;

    private const TO = 2025;

    /** Entre pontos, para não passar o limite por minuto. */
    private const PAUSE_S = 30;

    public function __construct(private readonly OpenMeteo $source) {}

    /**
     * @return list<array{name: string, elevation_m: int|null, months: list<Month>}> só os sítios já calculados
     */
    public function of(Itinerary $plan, Caminho $caminho): array
    {
        $result = [];
        $seen = [];

        foreach ($this->places($plan, $caminho) as $place) {
            [$lat, $lon] = self::key($place);
            $climate = isset($seen["{$lat},{$lon}"]) ? null : Climate::query()->where('lat', $lat)->where('lon', $lon)->first();
            if ($climate !== null) {
                $seen["{$lat},{$lon}"] = true;
                $result[] = [
                    'name' => $place['name'],
                    'elevation_m' => $place['elevation'] === null ? null : (int) round($place['elevation']),
                    'months' => $climate->months,
                ];
            }
        }

        return $result;
    }

    /**
     * Calcula os pontos que faltam, até `$max`.
     *
     * @param  callable(string): mixed  $progress
     * @return array{done: int, left: int}
     */
    public function fill(int $max, callable $progress): array
    {
        $missing = [];
        foreach (Caminho::query()->with('plans')->orderBy('position')->get() as $caminho) {
            foreach ($caminho->plans as $plan) {
                foreach ($this->places($plan, $caminho) as $place) {
                    $missing[implode(',', self::key($place))] ??= $place;
                }
            }
        }
        foreach (Climate::query()->get(['lat', 'lon']) as $known) {
            unset($missing["{$known->lat},{$known->lon}"]);
        }

        $done = 0;
        foreach (array_slice($missing, 0, $max) as $place) {
            if ($done > 0) {
                Sleep::for(self::PAUSE_S)->seconds();
            }

            $days = $this->source->history($place['lat'], $place['lon'], $place['elevation'], self::FROM, self::TO);
            if ($days === null) {
                $progress('O Open-Meteo não respondeu: continua na próxima vez.');
                break;
            }

            [$lat, $lon] = self::key($place);
            Climate::query()->create(['lat' => $lat, 'lon' => $lon, 'months' => self::months($days)]);
            $progress($place['name']);
            $done++;
        }

        return ['done' => $done, 'left' => count($missing) - $done];
    }

    /**
     * Médias de cada mês.
     *
     * @param  array{time: list<string>, temperature_2m_max: list<float|null>, temperature_2m_min: list<float|null>, precipitation_sum: list<float|null>}  $days
     * @return list<Month>
     */
    public static function months(array $days): array
    {
        $years = max(1, count(array_unique(array_map(fn (string $d) => substr($d, 0, 4), $days['time']))));
        /** @var array<int, list<array{max: float, min: float, rain: float}>> $byMonth */
        $byMonth = array_fill(1, 12, []);

        foreach ($days['time'] as $i => $date) {
            [$max, $min, $rain] = [$days['temperature_2m_max'][$i], $days['temperature_2m_min'][$i], $days['precipitation_sum'][$i]];

            if ($max !== null && $min !== null && $rain !== null) {
                $byMonth[(int) substr($date, 5, 2)][] = ['max' => $max, 'min' => $min, 'rain' => $rain];
            }
        }

        return array_values(array_map(function (array $rows) use ($years) {
            $perYear = fn (callable $counts) => (int) round(count(array_filter($rows, $counts)) / $years);

            return [
                'temp_max' => round(array_sum(array_column($rows, 'max')) / max(1, count($rows)), 1),
                'temp_min' => round(array_sum(array_column($rows, 'min')) / max(1, count($rows)), 1),
                'rain_mm' => (int) round(array_sum(array_column($rows, 'rain')) / $years),
                'rain_days' => $perYear(fn (array $d) => $d['rain'] >= 1),
                'hot_days' => $perYear(fn (array $d) => $d['max'] >= 30),
                'frost_days' => $perYear(fn (array $d) => $d['min'] <= 0),
            ];
        }, $byMonth));
    }

    /**
     * @return list<Place>
     */
    private function places(Itinerary $plan, Caminho $caminho): array
    {
        $row = DB::selectOne(<<<'SQL'
            WITH stages AS (
                SELECT it.position, it.day, t.geom FROM itinerary_tracks it JOIN tracks t ON t.id = it.track_id
                WHERE it.itinerary_id = ? AND it.kind = ?
            ), top AS (
                SELECT s.day, d.geom AS p FROM (
                    SELECT day, geom FROM stages ORDER BY ST_ZMax(geom) DESC LIMIT 1
                ) s, ST_DumpPoints(s.geom) d ORDER BY ST_Z(d.geom) DESC LIMIT 1
            ), first AS (SELECT ST_StartPoint(geom) AS p FROM stages ORDER BY position LIMIT 1),
            last AS (SELECT ST_EndPoint(geom) AS p FROM stages ORDER BY position DESC LIMIT 1)
            SELECT ST_X(first.p) AS x1, ST_Y(first.p) AS y1, ST_Z(first.p) AS z1,
                ST_X(top.p) AS x2, ST_Y(top.p) AS y2, ST_Z(top.p) AS z2, top.day,
                ST_X(last.p) AS x3, ST_Y(last.p) AS y3, ST_Z(last.p) AS z3
            FROM first, top, last
            SQL, [$plan->id, ItineraryTrack::KIND_STAGE]);

        if ($row === null) {
            return [];
        }

        $place = fn (string $name, int $n) => [
            'name' => $name,
            'lat' => round((float) $row->{"y{$n}"}, 3),
            'lon' => round((float) $row->{"x{$n}"}, 3),
            // Sem modelo de terreno a base guarda 0: aí vale a altitude do Open-Meteo.
            'elevation' => (float) $row->z2 > 0 ? round((float) $row->{"z{$n}"}) : null,
        ];

        $places = [$place($caminho->starts_at, 1)];
        if ((float) $row->z2 > 0) {
            $places[] = $place("Ponto mais alto (etapa {$row->day})", 2);
        }
        $places[] = $place($caminho->ends_at, 3);

        return $places;
    }

    /**
     * @param  Place  $place
     * @return array{0: string, 1: string}
     */
    private static function key(array $place): array
    {
        return [number_format($place['lat'], 1, '.', ''), number_format($place['lon'], 1, '.', '')];
    }
}
