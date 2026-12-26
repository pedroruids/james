<?php

namespace App\Tracks;

/**
 * Distância e subida acumuladas ao longo de um trilho, para saber o que há
 * entre dois pontos sem voltar a percorrer a linha.
 */
final readonly class TrackProfile
{
    /**
     * @param  non-empty-list<TrackPoint>  $points
     * @param  non-empty-list<float>  $distances  metros desde o início
     * @param  non-empty-list<float>  $gains  metros de subida desde o início
     * @param  non-empty-list<float>  $planar  comprimento em graus, como o ST_LineSubstring mede as frações
     */
    private function __construct(
        public array $points,
        private array $distances,
        private array $gains,
        private array $planar,
    ) {}

    /**
     * @param  non-empty-list<TrackPoint>  $points
     */
    public static function fromPoints(array $points): self
    {
        $distances = [0.0];
        $gains = [0.0];
        $planar = [0.0];
        $gain = 0.0;
        $reference = $points[0]->elevation;

        for ($i = 1, $n = count($points); $i < $n; $i++) {
            $previous = $points[$i - 1];
            $point = $points[$i];
            $distances[] = $distances[$i - 1] + TrackStatistics::haversine($previous, $point);
            $planar[] = $planar[$i - 1] + hypot($point->lon - $previous->lon, $point->lat - $previous->lat);

            // Mesma histerese do TrackStatistics, para os totais baterem certo.
            if ($point->elevation !== null) {
                $reference ??= $point->elevation;
                $delta = $point->elevation - $reference;

                if (abs($delta) >= TrackStatistics::ELEVATION_THRESHOLD_M) {
                    $gain += max(0.0, $delta);
                    $reference = $point->elevation;
                }
            }

            $gains[] = $gain;
        }

        return new self($points, $distances, $gains, $planar);
    }

    /**
     * Vários trilhos seguidos num perfil só. Os saltos entre eles não contam
     * como distância, e as frações deixam de servir para o TrackSlicer.
     *
     * @param  non-empty-list<self>  $profiles
     */
    public static function join(array $profiles): self
    {
        if (count($profiles) === 1) {
            return $profiles[0];
        }

        $points = $distances = $gains = $planar = [];
        $distance = $gain = $length = 0.0;

        foreach ($profiles as $profile) {
            foreach ($profile->points as $i => $point) {
                $points[] = $point;
                $distances[] = $distance + $profile->distances[$i];
                $gains[] = $gain + $profile->gains[$i];
                $planar[] = $length + $profile->planar[$i];
            }
            $distance += $profile->distanceM();
            $gain += $profile->gainM();
            $length += $profile->planar[count($profile->planar) - 1];
        }

        return new self($points, $distances, $gains, $planar);
    }

    /** Metros em linha reta do fim deste trilho ao início do outro. */
    public function gapTo(self $next): float
    {
        return TrackStatistics::haversine($this->points[count($this->points) - 1], $next->points[0]);
    }

    public function distanceM(): float
    {
        return $this->distances[count($this->distances) - 1];
    }

    public function gainM(): float
    {
        return $this->gains[count($this->gains) - 1];
    }

    /**
     * Os pontos entre duas distâncias, com as pontas interpoladas.
     *
     * @return list<TrackPoint>
     */
    public function pointsBetween(float $from, float $to): array
    {
        $inside = [];
        foreach ($this->points as $i => $point) {
            if ($this->distances[$i] > $from && $this->distances[$i] < $to) {
                $inside[] = $point;
            }
        }

        return [$this->pointAt($from), ...$inside, $this->pointAt($to)];
    }

    private function pointAt(float $distance): TrackPoint
    {
        $value = fn (callable $of) => self::interpolate($this->distances, array_map($of, $this->points), $distance);
        $flat = array_filter($this->points, fn (TrackPoint $p) => $p->elevation === null) !== [];

        return new TrackPoint(
            lat: $value(fn (TrackPoint $p) => $p->lat),
            lon: $value(fn (TrackPoint $p) => $p->lon),
            elevation: $flat ? null : $value(fn (TrackPoint $p) => (float) $p->elevation),
        );
    }

    /** Subida acumulada até `$distance` metros. */
    public function gainAt(float $distance): float
    {
        return self::interpolate($this->distances, $this->gains, $distance);
    }

    /** Fração (0..1) da linha, para o TrackSlicer, a `$distance` metros do início. */
    public function fractionAt(float $distance): float
    {
        $total = $this->planar[count($this->planar) - 1];

        return $total > 0 ? self::interpolate($this->distances, $this->planar, $distance) / $total : 0.0;
    }

    /** Metros desde o início até uma fração (0..1) da linha. */
    public function distanceAtFraction(float $fraction): float
    {
        return self::interpolate(
            $this->planar,
            $this->distances,
            $fraction * $this->planar[count($this->planar) - 1],
        );
    }

    /**
     * Distância a que o tempo estimado (função crescente da distância e da
     * subida) chega a `$target`.
     *
     * @param  callable(float, float): float  $effort
     */
    public function distanceAtEffort(callable $effort, float $target): float
    {
        $low = 0.0;
        $high = $this->distanceM();

        for ($i = 0; $i < 40 && $high - $low > 1; $i++) {
            $middle = ($low + $high) / 2;
            if ($effort($middle, $this->gainAt($middle)) < $target) {
                $low = $middle;
            } else {
                $high = $middle;
            }
        }

        return ($low + $high) / 2;
    }

    /**
     * Pontos para desenhar o mapa e o perfil, com as distâncias exatas do
     * trilho completo: [lon, lat, altitude, metros, subida].
     *
     * @return list<array{0: float, 1: float, 2: float|null, 3: float, 4: float}>
     */
    public function sampled(int $max): array
    {
        $step = $this->distanceM() / $max;
        $last = count($this->points) - 1;
        $samples = [];
        $next = 0.0;

        foreach ($this->points as $i => $point) {
            if ($this->distances[$i] < $next && $i !== $last) {
                continue;
            }

            $samples[] = [
                round($point->lon, 6),
                round($point->lat, 6),
                $point->elevation === null ? null : round($point->elevation, 1),
                round($this->distances[$i], 1),
                round($this->gains[$i], 1),
            ];
            $next = $this->distances[$i] + $step;
        }

        return $samples;
    }

    /**
     * Valor de `$ys` onde `$xs` (crescente) vale `$x`.
     *
     * @param  non-empty-list<float>  $xs
     * @param  non-empty-list<float>  $ys
     */
    private static function interpolate(array $xs, array $ys, float $x): float
    {
        $high = count($xs) - 1;

        if ($x <= $xs[0]) {
            return $ys[0];
        }

        if ($x >= $xs[$high]) {
            return $ys[$high];
        }

        $low = 0;
        while ($high - $low > 1) {
            $middle = intdiv($low + $high, 2);
            if ($xs[$middle] <= $x) {
                $low = $middle;
            } else {
                $high = $middle;
            }
        }

        $span = $xs[$high] - $xs[$low];

        return $span > 0 ? $ys[$low] + ($ys[$high] - $ys[$low]) * ($x - $xs[$low]) / $span : $ys[$low];
    }
}
