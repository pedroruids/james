<?php

namespace App\Itineraries;

use App\Enums\TravelMode;
use App\Models\Itinerary;
use App\Models\ItineraryTrack;
use App\Models\User;
use App\Tracks\Editor\TrackComposer;
use App\Tracks\Editor\TrackSlice;
use App\Tracks\Editor\TrackSlicer;
use App\Tracks\TrackParseException;
use App\Tracks\TrackProfile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * "Planear a minha rota" num Caminho: cria uma rota do utilizador com a parte
 * escolhida do plano oficial. As etapas inteiras apontam para os mesmos
 * trilhos; só as cortadas (ou com ligação) é que ganham trilhos novos.
 *
 * @phpstan-import-type Cut from StagePlanner
 * @phpstan-import-type Piece from RouteLine
 */
class PlanCopier
{
    /** Um primeiro dia com a ligação pode passar isto do tempo de um dia normal. */
    private const LINK_DAY = 1.15;

    public function __construct(
        private readonly TrackSlicer $slicer,
        private readonly TrackComposer $composer,
        private readonly StageAdjuster $adjuster,
        private readonly StagePlanner $planner,
    ) {}

    /**
     * Sem `$days` ficam os fins de etapa do Caminho; com `$days`, dias com o
     * mesmo esforço, a acabar onde haja onde dormir.
     *
     * @throws TrackParseException
     */
    public function copy(User $user, Itinerary $plan, string $name, ?PlanSpan $span = null, ?Carbon $startsOn = null, ?int $days = null): Itinerary
    {
        $line = $this->adjuster->line($plan);
        $official = $this->adjuster->current($line);
        $total = $line->profile->distanceM();
        $from = max(0.0, $span->from ?? 0.0);
        $to = min($total, $span->to ?? $total);

        if ($to - $from < StagePlanner::MIN_STAGE_M) {
            throw new TrackParseException('Escolhe um fim que fique depois do início.');
        }

        $link = $this->link($span);
        $linkM = $link?->distanceM() ?? 0.0;
        $points = array_merge(...array_map(fn (TrackSlice $s) => $s->points, $line->slices($from, $to, $this->slicer)));
        if ($points === []) {
            throw new TrackParseException('Escolhe um fim que fique depois do início.');
        }

        // Daqui para baixo as distâncias são metros desde a partida, já com a ligação.
        $profile = TrackProfile::fromPoints([...($link->points ?? []), ...$points]);
        $length = $linkM + $to - $from;
        $mode = $plan->mode ?? TravelMode::Foot;
        $joinName = $span->fromName ?? $official['start'];
        $startName = $link === null ? $joinName : ($span->linkFromName ?? 'Partida');
        $endName = $span->toName ?? $official['end'];

        $cuts = $days === null
            ? $this->officialCuts($line, $official['cuts'], $profile, $mode, $from, $to, $linkM, $joinName)
            : $this->evenCuts($line, $profile, $mode, $days, $from, $to, $linkM);

        return DB::transaction(function () use ($user, $plan, $name, $startsOn, $line, $link, $linkM, $from, $length, $cuts, $startName, $endName) {
            $copy = new Itinerary([
                'name' => $name,
                'description' => "A partir das etapas do {$plan->name}. Traçado © contribuidores do OpenStreetMap (ODbL).",
                'activity_type' => $plan->activity_type,
                'visibility' => 'private',
                'starts_on' => $startsOn,
            ]);
            $copy->forceFill(['user_id' => $user->id, 'source_itinerary_id' => $plan->id])->save();

            $a = 0.0;
            $fromName = $startName;
            $position = 0;
            /** @var array<int, int> $ids etapa do plano => etapa da cópia onde fica a maior parte */
            $ids = [];

            foreach ([...$cuts, ['distance_m' => $length, 'name' => $endName]] as $cut) {
                $b = $cut['distance_m'];
                $stageName = "{$fromName} → {$cut['name']}";
                $planFrom = $from + max(0.0, $a - $linkM);
                $planTo = $from + max(0.0, $b - $linkM);
                $whole = $a >= $linkM - 1 ? $this->wholeStage($line, $planFrom, $planTo) : null;

                if ($whole !== null) {
                    $leg = $this->leg($copy, $whole, ++$position, null);
                } else {
                    $slices = $line->slices($planFrom, $planTo, $this->slicer);
                    if ($link !== null && $a < $linkM - 1) {
                        $piece = $link->pointsBetween($a, min($b, $linkM));
                        array_unshift($slices, new TrackSlice(null, 0.0, 1.0, $piece, min($b, $linkM) - $a));
                    }

                    $track = $this->composer->composeSlices($user, $slices, [
                        'name' => "{$name} · {$stageName}",
                        'activity_type' => $copy->activity_type->value,
                        'visibility' => $copy->visibility->forTracks()->value,
                    ]);
                    $leg = $copy->legs()->create([
                        'track_id' => $track->id,
                        'kind' => ItineraryTrack::KIND_STAGE,
                        'name' => mb_substr($stageName, 0, 255),
                        'position' => ++$position,
                    ]);
                }

                foreach ($line->pieces as $piece) {
                    $middle = (max($piece['start'], $from) + min($piece['end'], $from + $length - $linkM)) / 2;
                    if ($middle >= $planFrom && $middle < $planTo) {
                        $ids[$piece['leg']->id] = $leg->id;
                    }
                }

                $a = $b;
                $fromName = $cut['name'];
            }

            $this->variants($copy, $plan, $line, $ids, $from, $from + $length - $linkM);
            $copy->renumber();

            return $copy->refresh();
        });
    }

    private function link(?PlanSpan $span): ?TrackProfile
    {
        if ($span === null || count($span->link) < 2) {
            return null;
        }

        $points = TrackComposer::fillElevations($this->composer->drawnPoints($span->link));

        return $points === [] ? null : TrackProfile::fromPoints($points);
    }

    /**
     * Os fins de etapa do Caminho entre as pontas escolhidas. Um bocado curto
     * que sobre no início ou no fim junta-se ao dia do lado, se couber.
     *
     * @param  list<array{distance_m: float, name: string, fixed: bool}>  $official
     * @return list<Cut>
     */
    private function officialCuts(RouteLine $line, array $official, TrackProfile $profile, TravelMode $mode, float $from, float $to, float $linkM, string $joinName): array
    {
        $length = $linkM + $to - $from;
        $daily = $mode->dailyMinutes();
        $minutes = fn (float $a, float $b) => $mode->minutes($b - $a, $profile->gainAt($b) - $profile->gainAt($a));
        $cuts = [];

        foreach ($official as $cut) {
            if ($cut['distance_m'] > $from + 1 && $cut['distance_m'] < $to - 1) {
                $cuts[] = ['distance_m' => $linkM + $cut['distance_m'] - $from, 'name' => $cut['name']];
            }
        }

        $first = 0;
        $start = 0.0;

        if ($linkM > 0 && ($linkM < StagePlanner::MIN_STAGE_M || $minutes(0.0, $cuts[0]['distance_m'] ?? $length) <= $daily * self::LINK_DAY)) {
            $linkM = 0.0;
        } elseif ($linkM > 0) {
            // A ligação ocupa um dia: dorme-se à entrada do Caminho.
            array_unshift($cuts, ['distance_m' => $linkM, 'name' => $joinName]);
            $first = 1;
            $start = $linkM;
        }

        // Menos de meio dia que cabe no dia do lado.
        $joins = fn (float $partM, float $part, float $both) => $partM < StagePlanner::MIN_STAGE_M
            || ($part < $daily / 2 && $both <= $daily);

        if (! $this->isStageEnd($line, $from) && isset($cuts[$first])) {
            $end = $cuts[$first]['distance_m'];
            $next = $cuts[$first + 1]['distance_m'] ?? $length;
            if ($joins($end - $start, $minutes($start, $end), $minutes($start, $next))) {
                array_splice($cuts, $first, 1);
            }
        }

        $last = count($cuts) - 1;
        if (! $this->isStageEnd($line, $to) && $last >= $first) {
            $end = $cuts[$last]['distance_m'];
            $previous = $cuts[$last - 1]['distance_m'] ?? 0.0;
            if ($joins($length - $end, $minutes($end, $length), $minutes($previous, $length))) {
                array_pop($cuts);
            }
        }

        return $cuts;
    }

    /**
     * @return list<Cut>
     */
    private function evenCuts(RouteLine $line, TrackProfile $profile, TravelMode $mode, int $days, float $from, float $to, float $linkM): array
    {
        if ($days < 2 || $profile->distanceM() < StagePlanner::MIN_TRACK_M) {
            return [];
        }

        $lodgings = [];
        foreach ($this->planner->routeLodgings($line) as $lodging) {
            if ($lodging['distance_m'] >= $from && $lodging['distance_m'] <= $to) {
                $lodgings[] = [...$lodging, 'distance_m' => $linkM + $lodging['distance_m'] - $from];
            }
        }

        return $this->planner->cuts($profile, $mode, min($days, $this->planner->maxDays($profile)), $lodgings);
    }

    private function isStageEnd(RouteLine $line, float $distance): bool
    {
        foreach ($line->pieces as $piece) {
            if (abs($piece['start'] - $distance) < 1 || abs($piece['end'] - $distance) < 1) {
                return true;
            }
        }

        return false;
    }

    /** A etapa do plano que vai exatamente de uma distância à outra. */
    private function wholeStage(RouteLine $line, float $from, float $to): ?ItineraryTrack
    {
        foreach ($line->pieces as $piece) {
            if (abs($piece['start'] - $from) < 1 && abs($piece['end'] - $to) < 1) {
                return $piece['leg'];
            }
        }

        return null;
    }

    /**
     * Variantes das etapas que ficaram, se começarem e acabarem na parte escolhida.
     *
     * @param  array<int, int>  $ids
     */
    private function variants(Itinerary $copy, Itinerary $plan, RouteLine $line, array $ids, float $from, float $to): void
    {
        $position = (int) $copy->legs()->max('position');

        foreach ($plan->optionalTracks()->get() as $leg) {
            $piece = null;
            foreach ($line->pieces as $candidate) {
                if ($candidate['leg']->id === $leg->alternative_to_id) {
                    $piece = $candidate;
                }
            }

            if ($piece !== null && isset($ids[$piece['leg']->id]) && $this->fits($leg, $piece, $from, $to)) {
                $this->leg($copy, $leg, ++$position, $ids[$piece['leg']->id]);
            }
        }
    }

    /**
     * @param  Piece  $piece
     */
    private function fits(ItineraryTrack $variant, array $piece, float $from, float $to): bool
    {
        if ($piece['start'] >= $from - 1 && $piece['end'] <= $to + 1) {
            return true;
        }

        $row = DB::selectOne(<<<'SQL'
            SELECT ST_LineLocatePoint(ST_Force2D(s.geom), ST_StartPoint(ST_Force2D(v.geom))) AS a,
                ST_LineLocatePoint(ST_Force2D(s.geom), ST_EndPoint(ST_Force2D(v.geom))) AS b
            FROM tracks s, tracks v WHERE s.id = ? AND v.id = ?
            SQL, [$piece['track']->id, $variant->track_id]);

        return $row !== null
            && $from - 1 <= $piece['start'] + $piece['profile']->distanceAtFraction((float) $row->a)
            && $to + 1 >= $piece['start'] + $piece['profile']->distanceAtFraction((float) $row->b);
    }

    private function leg(Itinerary $copy, ItineraryTrack $leg, int $position, ?int $alternativeTo): ItineraryTrack
    {
        return $copy->legs()->create([
            'track_id' => $leg->track_id,
            'kind' => $leg->kind,
            'name' => $leg->name,
            'position' => $position,
            'alternative_to_id' => $alternativeTo,
        ]);
    }
}
