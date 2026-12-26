<?php

namespace App\Itineraries;

use App\Enums\StopKind;
use App\Enums\TravelMode;
use App\Models\Itinerary;
use App\Models\ItineraryTrack;
use App\Models\User;
use App\Tracks\Editor\TrackComposer;
use App\Tracks\Editor\TrackSlicer;
use App\Tracks\TrackParseException;
use Illuminate\Support\Facades\DB;

/**
 * Junta etapas a uma rota, no fim ou no início, a partir dos planos oficiais
 * dos Caminhos que passam por essa ponta. Onde um Caminho acaba pode seguir-se
 * outro (de Santiago para Finisterra).
 *
 * @phpstan-type Stage array{id: int, name: string, start: float, end: float, from: array{0: float, 1: float}, to: array{0: float, 1: float}}
 * @phpstan-type Plan array{id: int, caminho: string, stages: non-empty-list<Stage>}
 * @phpstan-type Segment array{plan: Plan, from: float, to: float}
 * @phpstan-type Option array{key: string, name: string, caminho: string, distance_m: float, stages: int, lat: float, lon: float, segments: non-empty-list<Segment>}
 */
class RouteExtender
{
    public const AFTER = 'after';

    public const BEFORE = 'before';

    /** Até aqui (m) a ponta da rota conta como estando no Caminho. */
    private const REACH_M = 1000.0;

    /** Dois caminhos até à mesma terra com menos diferença do que isto (m) são o mesmo. */
    private const SAME_WAY_M = 3000.0;

    public function __construct(
        private readonly TrackSlicer $slicer,
        private readonly TrackComposer $composer,
        private readonly StageAdjuster $adjuster,
        private readonly StopPlacer $placer,
    ) {}

    /**
     * Até onde (ou desde onde) se pode acrescentar a rota.
     *
     * @return list<Option>
     */
    public function options(Itinerary $itinerary, string $side): array
    {
        $leg = $this->edge($itinerary, $side);
        if ($leg === null) {
            return [];
        }

        $mode = $itinerary->activity_type->travelMode() ?? TravelMode::Foot;

        return $this->from($this->tip($leg, $side), $mode, $side, $itinerary->source_itinerary_id);
    }

    /**
     * Para onde se pode continuar depois do fim de um plano oficial.
     *
     * @return list<Option>
     */
    public function beyond(Itinerary $plan): array
    {
        $last = $this->edge($plan, self::AFTER);

        return $last === null ? [] : $this->from($this->tip($last, self::AFTER), $plan->mode ?? TravelMode::Foot, self::AFTER, $plan->id);
    }

    /**
     * O traçado do que se juntaria, simplificado, para ver no mapa antes.
     *
     * @param  Option  $option
     * @return list<array{0: float, 1: float}>
     */
    public function outline(array $option): array
    {
        $line = [];

        foreach ($option['segments'] as $segment) {
            foreach ($segment['plan']['stages'] as $stage) {
                $length = max(1.0, $stage['end'] - $stage['start']);
                $from = max(0.0, ($segment['from'] - $stage['start']) / $length);
                $to = min(1.0, ($segment['to'] - $stage['start']) / $length);
                if ($to <= $from) {
                    continue;
                }

                $row = DB::selectOne(<<<'SQL'
                    SELECT ST_AsGeoJSON(ST_Simplify(ST_LineSubstring(ST_Force2D(t.geom), ?, ?), 0.0003), 5) AS line
                    FROM tracks t JOIN itinerary_tracks it ON it.track_id = t.id WHERE it.id = ?
                    SQL, [$from, $to, $stage['id']]);
                /** @var array{coordinates?: list<array{0: float, 1: float}>} $geometry */
                $geometry = json_decode((string) $row?->line, true) ?? [];
                array_push($line, ...($geometry['coordinates'] ?? []));
            }
        }

        return $line;
    }

    /**
     * @return Option quem pede vê o que juntou
     *
     * @throws TrackParseException
     */
    public function extend(User $user, Itinerary $itinerary, string $side, string $key): array
    {
        return DB::transaction(function () use ($user, $itinerary, $side, $key) {
            // Dois pedidos ao mesmo tempo: o segundo espera e já não encontra a mesma opção.
            Itinerary::query()->whereKey($itinerary->id)->lockForUpdate()->first();

            $option = collect($this->options($itinerary, $side))->firstWhere('key', $key)
                ?? throw new TrackParseException('A rota mudou entretanto. Recarrega a página e tenta outra vez.');

            if ($itinerary->stages()->count() + $option['stages'] > StagePlanner::MAX_DAYS) {
                throw new TrackParseException('Uma rota pode ter até '.StagePlanner::MAX_DAYS.' dias.');
            }

            // A etapa a que as novas se vão juntar: havendo opções, existe.
            $edge = $this->edge($itinerary, $side) ?? throw new TrackParseException('Esta rota ainda não tem etapas.');
            $edgeName = $this->edgeName($edge, $option, $side);

            if ($side === self::BEFORE) {
                $itinerary->legs()->reorder()->increment('position', 1000);
            }
            $position = $side === self::AFTER ? (int) $itinerary->legs()->max('position') : 0;
            $name = $side === self::AFTER ? $edgeName : $option['name'];
            $this->rename($itinerary, $side, $edge, $option['name']);

            // A rota acabava a meio de uma etapa do Caminho e ninguém dorme aí: essa etapa fica inteira.
            $segments = $this->complete($itinerary, $edge, $option['segments'], $side);

            $edgeName = LegReshaper::ends($edge->name ?? '')[$side === self::AFTER ? 1 : 0] ?? $edgeName;
            $name = $side === self::AFTER ? $edgeName : $name;

            foreach ($segments as $i => $segment) {
                $end = $side === self::BEFORE && $i === count($segments) - 1 ? $edgeName : null;
                [$position, $name] = $this->append($user, $itinerary, $segment, $position, $name, $end);
            }

            $itinerary->renumber();
            $this->placer->place($itinerary);

            return $option;
        });
    }

    /**
     * Se a ponta da rota mais o primeiro bocado novo derem uma etapa do Caminho,
     * a ponta passa a ser essa etapa. Devolve o que falta juntar.
     *
     * @param  non-empty-list<Segment>  $segments
     * @return list<Segment>
     */
    private function complete(Itinerary $itinerary, ItineraryTrack $edge, array $segments, string $side): array
    {
        $after = $side === self::AFTER;
        $at = $after ? 0 : count($segments) - 1;
        $segment = $segments[$at];
        $plan = $segment['plan'];
        $joint = $after ? $segment['from'] : $segment['to'];
        $other = $this->passing($this->tip($edge, $after ? self::BEFORE : self::AFTER), [$plan['id'] => $plan])[$plan['id']] ?? null;

        if ($other === null || $itinerary->stops()->where('itinerary_track_id', $edge->id)->where('kind', StopKind::Sleep)->exists()) {
            return $segments;
        }

        foreach ($plan['stages'] as $stage) {
            [$near, $far] = $after ? [$stage['start'], $stage['end']] : [$stage['end'], $stage['start']];
            $inside = $joint > $stage['start'] + 1 && $joint < $stage['end'] - 1;
            $reaches = $after ? $segment['to'] >= $far - 1 : $segment['from'] <= $far + 1;
            // A ponta tem de ser mesmo esse bocado, e não outro caminho entre as mesmas terras.
            $length = abs($joint - $near);
            $same = abs($edge->track->distance_m - $length) < max(StagePlanner::MIN_STAGE_M, $length * 0.05);

            if ($inside && $reaches && $same && abs($other - $near) < 1) {
                $names = LegReshaper::ends($edge->name ?? '');
                $town = self::townAt($plan, $far);
                $track = ItineraryTrack::query()->findOrFail($stage['id'])->track_id;
                $edge->update([
                    'track_id' => $track,
                    'name' => $names === null ? $stage['name'] : ($after ? "{$names[0]} → {$town}" : "{$town} → {$names[1]}"),
                ]);
                $segments[$at] = $after ? [...$segment, 'from' => $far] : [...$segment, 'to' => $far];

                return array_values(array_filter($segments, fn (array $s) => $s['to'] - $s['from'] >= StagePlanner::MIN_STAGE_M));
            }
        }

        return $segments;
    }

    /**
     * Junta as etapas de um bocado de um plano. As inteiras usam o mesmo trilho.
     *
     * @param  Segment  $segment
     * @return array{0: int, 1: string} a última posição e a terra onde se ficou
     */
    private function append(User $user, Itinerary $itinerary, array $segment, int $position, string $fromName, ?string $endName): array
    {
        $plan = Itinerary::query()->findOrFail($segment['plan']['id']);
        $line = $this->adjuster->line($plan);
        $scale = $line->profile->distanceM() / max(1.0, self::length($segment['plan']));
        $variants = $plan->optionalTracks()->get()->groupBy('alternative_to_id');
        $ranges = self::ranges($segment);

        foreach ($ranges as $i => [$from, $to, $first, $last]) {
            $toName = $i === count($ranges) - 1 && $endName !== null ? $endName : self::townAt($segment['plan'], $to);
            $name = mb_substr("{$fromName} → {$toName}", 0, 200);
            $piece = $line->pieces[$first];

            if ($first === $last && abs($from - $segment['plan']['stages'][$first]['start']) < 1 && abs($to - $segment['plan']['stages'][$first]['end']) < 1) {
                $leg = $itinerary->legs()->create([
                    'track_id' => $piece['track']->id,
                    'kind' => ItineraryTrack::KIND_STAGE,
                    'name' => $name,
                    'position' => ++$position,
                ]);

                foreach ($variants->get($piece['leg']->id, []) as $variant) {
                    $itinerary->legs()->create([
                        'track_id' => $variant->track_id,
                        'kind' => ItineraryTrack::KIND_OPTIONAL,
                        'name' => $variant->name,
                        'position' => ++$position,
                        'alternative_to_id' => $leg->id,
                    ]);
                }
            } else {
                $track = $this->composer->composeSlices($user, $line->slices($from * $scale, $to * $scale, $this->slicer), [
                    'name' => "{$itinerary->name} · {$name}",
                    'activity_type' => $itinerary->activity_type->value,
                    'visibility' => $itinerary->visibility->forTracks()->value,
                ]);
                $itinerary->legs()->create([
                    'track_id' => $track->id,
                    'kind' => ItineraryTrack::KIND_STAGE,
                    'name' => $name,
                    'position' => ++$position,
                ]);
            }

            $fromName = $toName;
        }

        return [$position, $fromName];
    }

    /**
     * Tira uma etapa. Se era uma das pontas, o nome da rota acompanha.
     */
    public function remove(Itinerary $itinerary, ItineraryTrack $leg): void
    {
        DB::transaction(function () use ($itinerary, $leg) {
            foreach ([self::AFTER, self::BEFORE] as $side) {
                if ($this->edge($itinerary, $side)?->is($leg)) {
                    $next = $itinerary->stages()->whereKeyNot($leg->id)
                        ->reorder('position', $side === self::AFTER ? 'desc' : 'asc')->first();
                    $town = LegReshaper::ends($next->name ?? '')[$side === self::AFTER ? 1 : 0] ?? null;
                    if ($town !== null) {
                        $this->rename($itinerary, $side, $leg, $town);
                    }
                }
            }

            $leg->delete();
            $itinerary->renumber();
            $this->placer->place($itinerary);
        });
    }

    /** A última etapa, ou a primeira. */
    private function edge(Itinerary $itinerary, string $side): ?ItineraryTrack
    {
        return $itinerary->stages()->reorder('position', $side === self::AFTER ? 'desc' : 'asc')->first();
    }

    /**
     * @param  array{0: float, 1: float}  $tip
     * @return list<Option>
     */
    private function from(array $tip, TravelMode $mode, string $side, ?int $preferred): array
    {
        $plans = $this->plans($mode);
        // O Caminho de onde a rota veio primeiro; os outros pela ordem do site.
        uasort($plans, fn (array $a, array $b) => ($b['id'] === $preferred) <=> ($a['id'] === $preferred));
        $options = [];

        foreach ($this->passing($tip, $plans) as $id => $at) {
            $plan = $plans[$id];
            $length = self::length($plan);
            $whole = $side === self::AFTER
                ? ['plan' => $plan, 'from' => $at, 'to' => $length]
                : ['plan' => $plan, 'from' => 0.0, 'to' => $at];

            array_push($options, ...$this->destinations([], $whole, $side));

            if ($whole['to'] - $whole['from'] < StagePlanner::MIN_STAGE_M) {
                continue;
            }

            // Onde este Caminho acaba (ou começa) pode pegar outro.
            $corner = $side === self::AFTER ? $plan['stages'][count($plan['stages']) - 1]['to'] : $plan['stages'][0]['from'];
            foreach ($this->passing($corner, array_diff_key($plans, [$id => true])) as $nextId => $nextAt) {
                $next = $plans[$nextId];
                $nextLength = self::length($next);
                // Só de ponta a ponta: a meio de outro Caminho seria outra viagem.
                if ($side === self::AFTER ? $nextAt < StagePlanner::MIN_STAGE_M : $nextLength - $nextAt < StagePlanner::MIN_STAGE_M) {
                    array_push($options, ...$this->destinations([$whole], ['plan' => $next, 'from' => 0.0, 'to' => $nextLength], $side));
                }
            }
        }

        return $this->distinct($options);
    }

    /**
     * Todas as terras onde se pode parar num bocado de um Caminho.
     *
     * @param  list<Segment>  $before  bocados que se fazem até chegar a este
     * @param  Segment  $segment
     * @return list<Option>
     */
    private function destinations(array $before, array $segment, string $side): array
    {
        $options = [];
        $stages = $segment['plan']['stages'];

        foreach ($side === self::AFTER ? $stages : array_reverse($stages) as $stage) {
            $part = $side === self::AFTER ? [...$segment, 'to' => $stage['end']] : [...$segment, 'from' => $stage['start']];
            if ($part['to'] - $part['from'] < StagePlanner::MIN_STAGE_M) {
                continue;
            }

            $segments = $side === self::AFTER ? [...$before, $part] : [$part, ...$before];
            [$lon, $lat] = $side === self::AFTER ? $stage['to'] : $stage['from'];
            $options[] = [
                'key' => implode('.', [...array_map(fn (array $s) => $s['plan']['id'], $before), $segment['plan']['id'], $stage['id']]),
                'name' => self::townAt($segment['plan'], $side === self::AFTER ? $stage['end'] : $stage['start']),
                'caminho' => $segment['plan']['caminho'],
                'distance_m' => round(array_sum(array_map(fn (array $s) => $s['to'] - $s['from'], $segments)), 1),
                'stages' => array_sum(array_map(fn (array $s) => count(self::ranges($s)), $segments)),
                'lat' => $lat,
                'lon' => $lon,
                'segments' => $segments,
            ];
        }

        return $options;
    }

    /**
     * Há Caminhos que partilham o fim: a mesma terra pelo mesmo caminho só aparece uma vez.
     *
     * @param  list<Option>  $options
     * @return list<Option>
     */
    private function distinct(array $options): array
    {
        $kept = [];

        foreach ($options as $option) {
            foreach ($kept as $other) {
                if ($other['name'] === $option['name'] && abs($other['distance_m'] - $option['distance_m']) < self::SAME_WAY_M) {
                    continue 2;
                }
            }
            $kept[] = $option;
        }

        return $kept;
    }

    /**
     * Dias de um bocado: os do plano; o que sobrar com menos de 500 m junta-se ao do lado.
     *
     * @param  Segment  $segment
     * @return non-empty-list<array{0: float, 1: float, 2: int, 3: int}> de, até, primeira e última etapa do plano
     */
    private static function ranges(array $segment): array
    {
        $ranges = [];
        $from = $segment['from'];
        $first = null;
        $last = 0;

        foreach ($segment['plan']['stages'] as $i => $stage) {
            if ($stage['end'] <= $from + 1 || $stage['start'] >= $segment['to'] - 1) {
                continue;
            }

            $first ??= $i;
            $last = $i;
            if ($stage['end'] - $from >= StagePlanner::MIN_STAGE_M && $segment['to'] - $stage['end'] >= StagePlanner::MIN_STAGE_M) {
                $ranges[] = [$from, $stage['end'], $first, $i];
                $from = $stage['end'];
                $first = null;
            }
        }

        $ranges[] = [$from, $segment['to'], $first ?? $last, $last];

        return $ranges;
    }

    /**
     * Os planos oficiais que passam por um ponto, e a quantos metros do início.
     *
     * @param  array{0: float, 1: float}  $point
     * @param  array<int, Plan>  $plans
     * @return array<int, float>
     */
    private function passing(array $point, array $plans): array
    {
        /** @var list<object{id: int, itinerary_id: int, f: float|string, away: float|string}> $rows */
        $rows = DB::select(<<<'SQL'
            WITH p AS (SELECT ST_SetSRID(ST_MakePoint(?, ?), 4326) AS g)
            SELECT it.id, it.itinerary_id, ST_LineLocatePoint(ST_Force2D(t.geom), p.g) AS f,
                ST_Distance(ST_Force2D(t.geom)::geography, p.g::geography) AS away
            FROM p, itinerary_tracks it
            JOIN itineraries i ON i.id = it.itinerary_id AND i.caminho_id IS NOT NULL
            JOIN tracks t ON t.id = it.track_id
            WHERE it.kind = 'stage' AND t.geom && ST_Expand(p.g, 0.03)
            ORDER BY away, it.position
            SQL, $point);
        $nearest = [];
        foreach ($rows as $row) {
            if ((float) $row->away <= self::REACH_M) {
                $nearest[$row->itinerary_id] ??= $row;
            }
        }
        $found = [];

        foreach ($plans as $id => $plan) {
            $row = $nearest[$id] ?? null;
            foreach ($row === null ? [] : $plan['stages'] as $stage) {
                if ($stage['id'] === $row->id) {
                    $at = $stage['start'] + ($stage['end'] - $stage['start']) * (float) $row->f;
                    // Quase num fim de etapa: é lá que se está, e as etapas seguintes ficam inteiras.
                    foreach ([$stage['start'], $stage['end']] as $edge) {
                        $at = abs($at - $edge) < StagePlanner::MIN_STAGE_M ? $edge : $at;
                    }
                    $found[$id] = $at;
                }
            }
        }

        return $found;
    }

    /**
     * @return array<int, Plan>
     */
    private function plans(TravelMode $mode): array
    {
        $rows = DB::select(<<<'SQL'
            SELECT i.id AS plan_id, c.name AS caminho, it.id, COALESCE(it.name, t.name) AS name, t.distance_m,
                ST_X(ST_StartPoint(t.geom)) AS ax, ST_Y(ST_StartPoint(t.geom)) AS ay,
                ST_X(ST_EndPoint(t.geom)) AS bx, ST_Y(ST_EndPoint(t.geom)) AS by
            FROM itineraries i
            JOIN caminhos c ON c.id = i.caminho_id
            JOIN itinerary_tracks it ON it.itinerary_id = i.id AND it.kind = 'stage'
            JOIN tracks t ON t.id = it.track_id
            WHERE i.mode = ?
            ORDER BY c.position, i.id, it.position
            SQL, [$mode->value]);
        $plans = [];

        foreach ($rows as $row) {
            $stages = $plans[$row->plan_id]['stages'] ?? [];
            $start = $stages === [] ? 0.0 : $stages[count($stages) - 1]['end'];
            $plans[$row->plan_id] = [
                'id' => $row->plan_id,
                'caminho' => $row->caminho,
                'stages' => [...$stages, [
                    'id' => $row->id,
                    'name' => $row->name,
                    'start' => $start,
                    'end' => $start + (float) $row->distance_m,
                    'from' => [(float) $row->ax, (float) $row->ay],
                    'to' => [(float) $row->bx, (float) $row->by],
                ]],
            ];
        }

        return $plans;
    }

    /**
     * @param  Plan  $plan
     */
    private static function length(array $plan): float
    {
        return $plan['stages'][count($plan['stages']) - 1]['end'];
    }

    /**
     * A terra onde acaba uma etapa, ou o quilómetro do Caminho.
     *
     * @param  Plan  $plan
     */
    private static function townAt(array $plan, float $distance): string
    {
        foreach ($plan['stages'] as $stage) {
            $ends = LegReshaper::ends($stage['name']);
            foreach ([[$stage['start'], 0], [$stage['end'], 1]] as [$at, $side]) {
                if ($ends !== null && abs($at - $distance) < 1) {
                    return mb_substr($ends[$side], 0, StagePlanner::MAX_NAME);
                }
            }
        }

        return StagePlanner::markName($distance);
    }

    /**
     * @return array{0: float, 1: float}
     */
    private function tip(ItineraryTrack $leg, string $side): array
    {
        $row = DB::selectOne(<<<'SQL'
            SELECT ST_X(p) AS lon, ST_Y(p) AS lat
            FROM (SELECT CASE WHEN ? = 'after' THEN ST_EndPoint(geom) ELSE ST_StartPoint(geom) END AS p FROM tracks WHERE id = ?) s
            SQL, [$side, $leg->track_id]);

        return [(float) $row?->lon, (float) $row?->lat];
    }

    /**
     * Como se chama a ponta a que se juntam as etapas. "Perto de X" só fazia
     * sentido enquanto a rota acabava ali: passa a ser a terra, ou o quilómetro.
     *
     * @param  Option  $option
     */
    private function edgeName(ItineraryTrack $edge, array $option, string $side): string
    {
        $ends = LegReshaper::ends($edge->name ?? $edge->track->name);
        $segments = $option['segments'];
        $here = $side === self::AFTER
            ? self::townAt($segments[0]['plan'], $segments[0]['from'])
            : self::townAt($segments[count($segments) - 1]['plan'], $segments[count($segments) - 1]['to']);

        if ($ends === null) {
            return $here;
        }

        $name = $ends[$side === self::AFTER ? 1 : 0];
        if ($side !== self::AFTER || ! str_starts_with($name, 'Perto de ')) {
            return mb_substr($name, 0, StagePlanner::MAX_NAME);
        }

        $edge->update(['name' => "{$ends[0]} → {$here}"]);

        return $here;
    }

    /** O nome dado ao criar ("… desde A até B") acompanha a ponta nova. */
    private function rename(Itinerary $itinerary, string $side, ItineraryTrack $edge, string $newEnd): void
    {
        $old = LegReshaper::ends($edge->getOriginal('name') ?? '')[$side === self::AFTER ? 1 : 0] ?? null;
        if ($old === null) {
            return;
        }

        $name = $side === self::AFTER
            ? preg_replace('/ até (Perto de .+|'.preg_quote($old, '/').')$/u', ' até '.addcslashes($newEnd, '\\$'), $itinerary->name)
            : preg_replace('/ desde '.preg_quote($old, '/').'(?= até |$)/u', ' desde '.addcslashes($newEnd, '\\$'), $itinerary->name);

        $itinerary->update(['name' => mb_substr($name ?? $itinerary->name, 0, 200)]);
    }
}
