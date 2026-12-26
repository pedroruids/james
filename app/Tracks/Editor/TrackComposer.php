<?php

namespace App\Tracks\Editor;

use App\Itineraries\GpxWriter;
use App\Models\Track;
use App\Models\TrackSegment;
use App\Models\User;
use App\Terrain\ElevationProvider;
use App\Terrain\NullElevationProvider;
use App\Tracks\ParsedTrack;
use App\Tracks\TrackImporter;
use App\Tracks\TrackParseException;
use App\Tracks\TrackPoint;
use App\Tracks\TrackStatistics;
use Illuminate\Support\Facades\DB;

/**
 * Junta troços desenhados e reutilizados num trilho novo (GPX), guardando
 * de onde veio cada troço reutilizado.
 *
 * @phpstan-type DrawnSegment array{kind: 'drawn', points: list<array{0: float, 1: float}>}
 * @phpstan-type ReusedSegment array{kind: 'reused', track_id: int, from: array{0: float, 1: float}, to: array{0: float, 1: float}}
 */
class TrackComposer
{
    public function __construct(
        private readonly TrackSlicer $slicer,
        private readonly TrackImporter $importer,
        private readonly GpxWriter $gpx,
        private readonly ElevationProvider $elevations,
    ) {}

    /** Distância máxima (m) entre pontos desenhados quando há modelo de terreno. */
    public const DENSIFY_STEP_M = 25.0;

    /**
     * @param  list<DrawnSegment|ReusedSegment>  $segments
     * @param  array{name: string, description?: ?string, activity_type: string, visibility: string}  $attributes
     *
     * @throws TrackParseException
     */
    public function compose(User $user, array $segments, array $attributes): Track
    {
        /** @var list<TrackPoint> $points */
        $points = [];
        $records = [];

        foreach ($segments as $position => $segment) {
            $slice = null;

            if ($segment['kind'] === TrackSegment::KIND_REUSED) {
                $source = Track::query()->visibleTo($user)->whereKey($segment['track_id'])->first()
                    ?? throw new TrackParseException('Um dos trilhos reutilizados não existe ou é privado.');
                $slice = $this->slicer->slice($source, $segment['from'], $segment['to']);
                $piece = $slice->points;
            } else {
                $piece = $this->drawnPoints($segment['points']);
            }

            $added = $this->append($points, $piece);

            $records[] = [
                'position' => $position + 1,
                'kind' => $segment['kind'],
                'source_track_id' => $slice?->trackId,
                'from_fraction' => $slice?->fromFraction,
                'to_fraction' => $slice?->toFraction,
                'points_count' => count($piece),
                'distance_m' => $added,
            ];
        }

        return $this->finish($user, $points, $records, $attributes);
    }

    /**
     * Trilho novo feito de partes de trilhos existentes (ex.: unir ou dividir
     * etapas de uma rota), com o crédito de cada parte ao trilho de origem.
     *
     * @param  list<TrackSlice>  $slices
     * @param  array{name: string, description?: ?string, activity_type: string, visibility: string}  $attributes
     *
     * @throws TrackParseException
     */
    public function composeSlices(User $user, array $slices, array $attributes): Track
    {
        /** @var list<TrackPoint> $points */
        $points = [];
        $records = [];

        foreach ($slices as $position => $slice) {
            $added = $this->append($points, $slice->points);

            $records[] = [
                'position' => $position + 1,
                'kind' => $slice->trackId === null ? TrackSegment::KIND_DRAWN : TrackSegment::KIND_REUSED,
                'source_track_id' => $slice->trackId,
                'from_fraction' => $slice->trackId === null ? null : $slice->fromFraction,
                'to_fraction' => $slice->trackId === null ? null : $slice->toFraction,
                'points_count' => count($slice->points),
                'distance_m' => $added,
            ];
        }

        return $this->finish($user, $points, $records, $attributes);
    }

    /**
     * @param  list<TrackPoint>  $points
     * @param  list<array<string, mixed>>  $records
     * @param  array{name: string, description?: ?string, activity_type: string, visibility: string}  $attributes
     *
     * @throws TrackParseException
     */
    private function finish(User $user, array $points, array $records, array $attributes): Track
    {
        if (count($points) < 2) {
            throw new TrackParseException('O trilho precisa de pelo menos dois pontos.');
        }

        $points = self::fillElevations($points);
        $parsed = new ParsedTrack('gpx', $points, $attributes['name'], $attributes['description'] ?? null);
        $contents = $this->gpx->write($attributes['name'], [[
            'name' => $attributes['name'],
            'type' => $attributes['activity_type'],
            'coordinates' => self::coordinates($points),
        ]]);

        return DB::transaction(function () use ($user, $parsed, $contents, $attributes, $records) {
            $track = $this->importer->store($user, $parsed, $contents, $attributes);
            $track->segments()->createMany($records);

            return $track;
        });
    }

    /**
     * Pontos desenhados (ou encaixados nos caminhos) com a altitude do modelo
     * de terreno. As retas longas ganham pontos intermédios para o perfil
     * acompanhar o relevo.
     *
     * @param  list<array{0: float, 1: float}>  $coordinates
     * @return list<TrackPoint>
     */
    public function drawnPoints(array $coordinates): array
    {
        if ($this->elevations instanceof NullElevationProvider) {
            return array_map(fn (array $c) => new TrackPoint(lat: (float) $c[1], lon: (float) $c[0]), $coordinates);
        }

        $dense = self::densify($coordinates, self::DENSIFY_STEP_M);
        $elevations = $this->elevations->elevations($dense);

        return array_map(
            fn (array $c, ?float $e) => new TrackPoint(lat: $c[1], lon: $c[0], elevation: $e),
            $dense,
            $elevations,
        );
    }

    /**
     * @param  list<array{0: float, 1: float}>  $coordinates
     * @return list<array{0: float, 1: float}>
     */
    public static function densify(array $coordinates, float $step): array
    {
        $result = [];

        foreach ($coordinates as $i => $c) {
            $c = [(float) $c[0], (float) $c[1]];

            if ($i > 0) {
                $prev = $result[count($result) - 1];
                $distance = TrackStatistics::haversine(
                    new TrackPoint(lat: $prev[1], lon: $prev[0]),
                    new TrackPoint(lat: $c[1], lon: $c[0]),
                );
                $pieces = (int) ceil($distance / $step);
                for ($k = 1; $k < $pieces; $k++) {
                    $t = $k / $pieces;
                    $result[] = [
                        round($prev[0] + ($c[0] - $prev[0]) * $t, 7),
                        round($prev[1] + ($c[1] - $prev[1]) * $t, 7),
                    ];
                }
            }

            $result[] = $c;
        }

        return $result;
    }

    /**
     * Acrescenta os pontos de um troço à linha e devolve a distância
     * acrescentada (incluindo a ligação ao fim do troço anterior).
     *
     * @param  list<TrackPoint>  $points
     * @param  list<TrackPoint>  $piece
     */
    private function append(array &$points, array $piece): float
    {
        $distance = 0.0;

        foreach ($piece as $point) {
            $last = $points[count($points) - 1] ?? null;

            if ($last !== null) {
                $step = TrackStatistics::haversine($last, $point);
                if ($step < 0.05) {
                    // Mesmo ponto (junção de troços): fica o que tem altitude.
                    if ($last->elevation === null && $point->elevation !== null) {
                        $points[count($points) - 1] = $point;
                    }

                    continue;
                }
                $distance += $step;
            }

            $points[] = $point;
        }

        return round($distance, 1);
    }

    /**
     * Pontos ainda sem altitude (sem modelo de terreno, ou fora dele):
     * interpolamos entre as altitudes conhecidas dos troços reutilizados.
     *
     * @param  list<TrackPoint>  $points
     * @return list<TrackPoint>
     */
    public static function fillElevations(array $points): array
    {
        $known = [];
        $along = [0.0];
        foreach ($points as $i => $p) {
            if ($i > 0) {
                $along[$i] = $along[$i - 1] + TrackStatistics::haversine($points[$i - 1], $p);
            }
            if ($p->elevation !== null) {
                $known[] = $i;
            }
        }

        if ($known === [] || count($known) === count($points)) {
            return $points;
        }

        $result = [];
        $k = 0;
        foreach ($points as $i => $p) {
            if ($p->elevation !== null) {
                $result[] = $p;

                continue;
            }

            while ($k < count($known) - 1 && $known[$k + 1] < $i) {
                $k++;
            }

            $before = $known[$k] < $i ? $known[$k] : null;
            $after = null;
            foreach (array_slice($known, $k) as $j) {
                if ($j > $i) {
                    $after = $j;
                    break;
                }
            }

            if ($before !== null && $after !== null) {
                $eBefore = (float) $points[$before]->elevation;
                $eAfter = (float) $points[$after]->elevation;
                $span = $along[$after] - $along[$before];
                $t = $span > 0 ? ($along[$i] - $along[$before]) / $span : 0;
                $elevation = $eBefore + ($eAfter - $eBefore) * $t;
            } else {
                $elevation = $points[$before ?? $after ?? $i]->elevation;
            }

            $result[] = new TrackPoint(lat: $p->lat, lon: $p->lon, elevation: $elevation === null ? null : round($elevation, 1));
        }

        return $result;
    }

    /**
     * @param  list<TrackPoint>  $points
     * @return list<list<float>> [lon, lat, altitude?]
     */
    public static function coordinates(array $points): array
    {
        return array_map(
            fn (TrackPoint $p) => $p->elevation === null
                ? [round($p->lon, 7), round($p->lat, 7)]
                : [round($p->lon, 7), round($p->lat, 7), round($p->elevation, 1)],
            $points,
        );
    }
}
