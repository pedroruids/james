<?php

namespace App\Tracks;

final readonly class TrackStatistics
{
    /** Ganhos/perdas abaixo deste valor (m) são tratados como ruído do GPS/barómetro. */
    public const ELEVATION_THRESHOLD_M = 3.0;

    private const EARTH_RADIUS_M = 6371008.8;

    public function __construct(
        public float $distanceM,
        public ?float $elevationGainM,
        public ?float $elevationLossM,
        public ?float $minElevationM,
        public ?float $maxElevationM,
        public ?int $durationS,
        public ?\DateTimeImmutable $startedAt,
    ) {}

    /**
     * @param  list<TrackPoint>  $points
     */
    public static function fromPoints(array $points): self
    {
        $distance = 0.0;
        for ($i = 1, $n = count($points); $i < $n; $i++) {
            $distance += self::haversine($points[$i - 1], $points[$i]);
        }

        $elevations = array_values(array_filter(
            array_map(fn (TrackPoint $p) => $p->elevation, $points),
            fn (?float $e) => $e !== null,
        ));

        [$gain, $loss] = self::gainAndLoss($elevations);

        $times = array_values(array_filter(array_map(fn (TrackPoint $p) => $p->time, $points)));
        $startedAt = $times[0] ?? null;
        $duration = count($times) >= 2
            ? max(0, end($times)->getTimestamp() - $times[0]->getTimestamp())
            : null;

        return new self(
            distanceM: round($distance, 1),
            elevationGainM: $gain,
            elevationLossM: $loss,
            minElevationM: $elevations ? min($elevations) : null,
            maxElevationM: $elevations ? max($elevations) : null,
            durationS: $duration,
            startedAt: $startedAt,
        );
    }

    public static function haversine(TrackPoint $a, TrackPoint $b): float
    {
        $lat1 = deg2rad($a->lat);
        $lat2 = deg2rad($b->lat);
        $dLat = $lat2 - $lat1;
        $dLon = deg2rad($b->lon - $a->lon);

        $h = sin($dLat / 2) ** 2 + cos($lat1) * cos($lat2) * sin($dLon / 2) ** 2;

        return 2 * self::EARTH_RADIUS_M * asin(min(1, sqrt($h)));
    }

    /**
     * Subida/descida acumulada com histerese: só conta uma variação quando
     * se afasta mais do que o limiar do último ponto de referência.
     *
     * @param  list<float>  $elevations
     * @return array{0: ?float, 1: ?float}
     */
    private static function gainAndLoss(array $elevations): array
    {
        if (count($elevations) < 2) {
            return [null, null];
        }

        $gain = 0.0;
        $loss = 0.0;
        $reference = $elevations[0];

        foreach ($elevations as $elevation) {
            $delta = $elevation - $reference;

            if ($delta >= self::ELEVATION_THRESHOLD_M) {
                $gain += $delta;
                $reference = $elevation;
            } elseif ($delta <= -self::ELEVATION_THRESHOLD_M) {
                $loss -= $delta;
                $reference = $elevation;
            }
        }

        return [round($gain, 1), round($loss, 1)];
    }
}
