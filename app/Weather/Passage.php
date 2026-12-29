<?php

namespace App\Weather;

use App\Enums\TravelMode;
use App\Models\Track;
use App\Tracks\TrackPoint;
use App\Tracks\TrackProfile;

/**
 * Por onde se passa a cada hora num trilho, ao ritmo do modo e sem paragens.
 *
 * @phpstan-type Spot array{at_m: float, minutes: float, lat: float, lon: float, elevation: float|null, cell: string}
 * @phpstan-type Piece array{from_m: float, to_m: float, minutes: float, bearing: float, cell: string}
 */
final readonly class Passage
{
    /** Simplificação da linha (graus, ~20 m): os totais acertam-se pelos do trilho. */
    public const TOLERANCE = 0.0002;

    /** Mais do que isto de seguida já não é um dia: o resto fica por mostrar. */
    public const MAX_MINUTES = 14 * 60;

    /** Troços para o vento. */
    private const PIECES = 40;

    /**
     * @param  non-empty-list<Spot>  $spots  de hora a hora, com o início e o fim
     * @param  list<Piece>  $pieces
     */
    private function __construct(
        public array $spots,
        public array $pieces,
        public float $minutes,
        public float $distanceM,
        public bool $complete,
    ) {}

    /**
     * @param  Track  $track  com `withGeoJson()`
     */
    public static function of(Track $track, TravelMode $mode): ?self
    {
        $points = array_map(
            fn (array $c) => new TrackPoint(lat: $c[1], lon: $c[0], elevation: $c[2] ?? null),
            $track->coordinates(),
        );

        if (count($points) < 2) {
            return null;
        }

        $profile = TrackProfile::fromPoints($points);
        if ($profile->distanceM() <= 0) {
            return null;
        }

        // A linha simplificada é um pouco mais curta e sobe menos do que o trilho.
        $stretch = $track->distance_m > 0 ? $track->distance_m / $profile->distanceM() : 1.0;
        $climb = $profile->gainM() > 0 && $track->elevation_gain_m !== null ? $track->elevation_gain_m / $profile->gainM() : 1.0;
        $effort = fn (float $distance, float $gain) => $mode->minutes($distance * $stretch, $gain * $climb);

        $total = $effort($profile->distanceM(), $profile->gainM());
        $minutes = min($total, self::MAX_MINUTES);
        $end = $minutes < $total ? $profile->distanceAtEffort($effort, $minutes) : $profile->distanceM();

        $spots = [];
        for ($at = 0.0; $at < $minutes - 20 || $at === 0.0; $at += 60) {
            $spots[] = self::spot($profile, $at === 0.0 ? 0.0 : $profile->distanceAtEffort($effort, $at), $at, $stretch);
        }
        $spots[] = self::spot($profile, $end, $minutes, $stretch);

        $pieces = [];
        for ($i = 0; $i < self::PIECES; $i++) {
            $from = $end * $i / self::PIECES;
            $to = $end * ($i + 1) / self::PIECES;
            [$a, $b] = [$profile->pointAt($from), $profile->pointAt($to)];
            $middle = ($from + $to) / 2;
            $time = $effort($middle, $profile->gainAt($middle));

            $pieces[] = [
                'from_m' => $from * $stretch,
                'to_m' => $to * $stretch,
                'minutes' => $time,
                'bearing' => self::bearing($a, $b),
                // As quadrículas já pedidas para as horas chegam para o vento.
                'cell' => $spots[min(count($spots) - 1, (int) round($time / 60))]['cell'],
            ];
        }

        return new self($spots, $pieces, $minutes, $end * $stretch, $minutes >= $total);
    }

    /**
     * @return list<string>
     */
    public function cells(): array
    {
        return array_values(array_unique(array_column($this->spots, 'cell')));
    }

    /**
     * @return Spot
     */
    private static function spot(TrackProfile $profile, float $distance, float $minutes, float $stretch): array
    {
        $point = $profile->pointAt($distance);

        return [
            'at_m' => round($distance * $stretch),
            'minutes' => $minutes,
            'lat' => $point->lat,
            'lon' => $point->lon,
            'elevation' => $point->elevation,
            'cell' => OpenMeteo::cell($point->lat, $point->lon),
        ];
    }

    /** Rumo em graus (0 = norte, 90 = este). */
    private static function bearing(TrackPoint $a, TrackPoint $b): float
    {
        $east = ($b->lon - $a->lon) * cos(deg2rad(($a->lat + $b->lat) / 2));

        return fmod(rad2deg(atan2($east, $b->lat - $a->lat)) + 360, 360);
    }
}
