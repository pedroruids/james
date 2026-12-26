<?php

namespace App\Itineraries;

use App\Models\ItineraryTrack;
use App\Models\Track;
use App\Support\Memory;
use App\Tracks\Editor\TrackSlice;
use App\Tracks\Editor\TrackSlicer;
use App\Tracks\TrackParseException;
use App\Tracks\TrackPoint;
use App\Tracks\TrackProfile;

/**
 * As etapas de uma rota, umas a seguir às outras, como se fossem um trilho só.
 * As distâncias são metros desde o início da rota, sem contar os saltos entre
 * o fim de uma etapa e o início da seguinte.
 *
 * @phpstan-type Piece array{leg: ItineraryTrack, track: Track, profile: TrackProfile, start: float, end: float}
 */
final readonly class RouteLine
{
    /** Entre etapas mais afastadas do que isto (m) não se passa a pé: o fim do dia fica preso. */
    public const MAX_GAP_M = 500.0;

    /**
     * @param  non-empty-list<Piece>  $pieces
     */
    private function __construct(
        public array $pieces,
        public TrackProfile $profile,
    ) {}

    /**
     * @param  iterable<ItineraryTrack>  $stages  etapas por ordem, com o `track`
     *
     * @throws TrackParseException
     */
    public static function fromStages(iterable $stages, TrackSlicer $slicer): self
    {
        Memory::forLargeTracks();
        $pieces = [];
        $start = 0.0;

        foreach ($stages as $leg) {
            $points = $slicer->sliceFractions($leg->track, 0.0, 1.0)->points;
            if ($points === []) {
                throw new TrackParseException('Uma das etapas não tem pontos suficientes.');
            }

            $profile = TrackProfile::fromPoints($points);
            $end = $start + $profile->distanceM();
            $pieces[] = ['leg' => $leg, 'track' => $leg->track, 'profile' => $profile, 'start' => $start, 'end' => $end];
            $start = $end;
        }

        if ($pieces === []) {
            throw new TrackParseException('Esta rota ainda não tem etapas.');
        }

        return new self($pieces, TrackProfile::join(array_column($pieces, 'profile')));
    }

    /**
     * Fins de etapa a que se segue um salto: não podem sair do sítio.
     *
     * @return list<float>
     */
    public function fixedEnds(): array
    {
        $fixed = [];

        for ($i = 1, $n = count($this->pieces); $i < $n; $i++) {
            if ($this->pieces[$i - 1]['profile']->gapTo($this->pieces[$i]['profile']) > self::MAX_GAP_M) {
                $fixed[] = $this->pieces[$i]['start'];
            }
        }

        return $fixed;
    }

    /** Muda quando as etapas mudam: evita guardar por cima do que outra janela fez. */
    public function version(): string
    {
        return implode('-', array_map(fn (array $piece) => $piece['track']->id, $this->pieces));
    }

    /**
     * Partes dos trilhos das etapas entre duas distâncias da rota.
     *
     * @return list<TrackSlice>
     */
    public function slices(float $from, float $to, TrackSlicer $slicer): array
    {
        $slices = [];

        foreach ($this->pieces as $piece) {
            $a = max($from, $piece['start']);
            $b = min($to, $piece['end']);
            if ($b - $a < 1) {
                continue;
            }

            $slice = $slicer->sliceFractions(
                $piece['track'],
                $a - $piece['start'] < 1 ? 0.0 : $piece['profile']->fractionAt($a - $piece['start']),
                $piece['end'] - $b < 1 ? 1.0 : $piece['profile']->fractionAt($b - $piece['start']),
            );
            $slices[] = self::withRealElevation($piece['track'], $slice);
        }

        return $slices;
    }

    /**
     * Na base, um trilho sem altitude tem zeros: sem isto as etapas novas
     * passavam a dizer que estão ao nível do mar.
     */
    public static function withRealElevation(Track $track, TrackSlice $slice): TrackSlice
    {
        if ($track->elevation_gain_m !== null) {
            return $slice;
        }

        return new TrackSlice(
            $slice->trackId,
            $slice->fromFraction,
            $slice->toFraction,
            array_map(fn (TrackPoint $p) => new TrackPoint(lat: $p->lat, lon: $p->lon), $slice->points),
            $slice->distanceM,
        );
    }
}
