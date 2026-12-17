<?php

namespace App\Tracks\Editor;

use App\Models\Track;
use App\Tracks\TrackParseException;
use App\Tracks\TrackPoint;
use App\Tracks\TrackStatistics;
use Illuminate\Support\Facades\DB;

/**
 * Corta um trilho entre os pontos da linha mais próximos de dois cliques
 * (ST_LineLocatePoint + ST_LineSubstring), mantendo a altitude.
 */
class TrackSlicer
{
    /** Um clique mais longe do trilho do que isto (m) não conta. */
    public const MAX_SNAP_M = 300.0;

    /**
     * @param  array{0: float, 1: float}  $from  [lon, lat]
     * @param  array{0: float, 1: float}  $to  [lon, lat]
     *
     * @throws TrackParseException
     */
    public function slice(Track $track, array $from, array $to): TrackSlice
    {
        $row = (array) DB::selectOne(<<<'SQL'
            SELECT s.a, s.b,
                ST_AsGeoJSON(ST_LineSubstring(s.geom, LEAST(s.a, s.b), GREATEST(s.a, s.b)), 7) AS geojson,
                ST_Distance(ST_Force2D(s.geom)::geography, s.p1::geography) AS d1,
                ST_Distance(ST_Force2D(s.geom)::geography, s.p2::geography) AS d2
            FROM (
                SELECT t.geom, p.p1, p.p2,
                    ST_LineLocatePoint(ST_Force2D(t.geom), p.p1) AS a,
                    ST_LineLocatePoint(ST_Force2D(t.geom), p.p2) AS b
                FROM tracks t,
                    LATERAL (SELECT ST_SetSRID(ST_MakePoint(?, ?), 4326) AS p1,
                                    ST_SetSRID(ST_MakePoint(?, ?), 4326) AS p2) p
                WHERE t.id = ?
            ) s
            SQL, [$from[0], $from[1], $to[0], $to[1], $track->id]);

        if ($row === []) {
            throw new TrackParseException('Esse trilho não existe.');
        }

        if ((float) $row['d1'] > self::MAX_SNAP_M || (float) $row['d2'] > self::MAX_SNAP_M) {
            throw new TrackParseException('Escolhe dois pontos em cima do trilho.');
        }

        $a = (float) $row['a'];
        $b = (float) $row['b'];
        $geometry = is_string($row['geojson']) ? json_decode($row['geojson'], true) : null;
        $coordinates = is_array($geometry) && ($geometry['type'] ?? null) === 'LineString'
            ? $geometry['coordinates']
            : [];

        if (abs($a - $b) < 1e-9 || count($coordinates) < 2) {
            throw new TrackParseException('Escolhe dois pontos diferentes do trilho.');
        }

        $points = self::points($coordinates);

        if ($a > $b) {
            $points = array_reverse($points);
        }

        return new TrackSlice(
            trackId: $track->id,
            fromFraction: $a,
            toFraction: $b,
            points: $points,
            distanceM: TrackStatistics::fromPoints($points)->distanceM,
        );
    }

    /**
     * Fração (0..1) do ponto da linha mais próximo de [lon, lat].
     *
     * @param  array{0: float, 1: float}  $point  [lon, lat]
     *
     * @throws TrackParseException
     */
    public function locate(Track $track, array $point): float
    {
        $row = (array) DB::selectOne(<<<'SQL'
            SELECT ST_LineLocatePoint(ST_Force2D(t.geom), p.p) AS f,
                ST_Distance(ST_Force2D(t.geom)::geography, p.p::geography) AS d
            FROM tracks t,
                LATERAL (SELECT ST_SetSRID(ST_MakePoint(?, ?), 4326) AS p) p
            WHERE t.id = ?
            SQL, [$point[0], $point[1], $track->id]);

        if ($row === []) {
            throw new TrackParseException('Esse trilho não existe.');
        }

        if ((float) $row['d'] > self::MAX_SNAP_M) {
            throw new TrackParseException('Marca um ponto em cima do trilho.');
        }

        return (float) $row['f'];
    }

    /**
     * Parte do trilho entre duas frações (0..1), no sentido de $from para $to.
     *
     * @throws TrackParseException
     */
    public function sliceFractions(Track $track, float $from, float $to): TrackSlice
    {
        $from = max(0.0, min(1.0, $from));
        $to = max(0.0, min(1.0, $to));

        if (abs($from - $to) < 1e-9) {
            throw new TrackParseException('O troço não pode ter comprimento zero.');
        }

        $row = (array) DB::selectOne(<<<'SQL'
            SELECT ST_AsGeoJSON(ST_LineSubstring(t.geom, ?, ?), 7) AS geojson
            FROM tracks t WHERE t.id = ?
            SQL, [min($from, $to), max($from, $to), $track->id]);

        $geometry = is_string($row['geojson'] ?? null) ? json_decode($row['geojson'], true) : null;
        $coordinates = is_array($geometry) && ($geometry['type'] ?? null) === 'LineString'
            ? $geometry['coordinates']
            : [];

        if (count($coordinates) < 2) {
            throw new TrackParseException('Esse trilho não tem pontos suficientes.');
        }

        $points = self::points($coordinates);

        if ($from > $to) {
            $points = array_reverse($points);
        }

        return new TrackSlice(
            trackId: $track->id,
            fromFraction: $from,
            toFraction: $to,
            points: $points,
            distanceM: TrackStatistics::fromPoints($points)->distanceM,
        );
    }

    /**
     * @param  list<list<float|int>>  $coordinates
     * @return list<TrackPoint>
     */
    private static function points(array $coordinates): array
    {
        $points = [];
        foreach ($coordinates as $c) {
            $points[] = new TrackPoint(
                lat: (float) $c[1],
                lon: (float) $c[0],
                elevation: isset($c[2]) ? (float) $c[2] : null,
            );
        }

        return $points;
    }
}
