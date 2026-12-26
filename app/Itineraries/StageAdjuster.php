<?php

namespace App\Itineraries;

use App\Models\Itinerary;
use App\Models\ItineraryTrack;
use App\Models\Track;
use App\Models\User;
use App\Tracks\Editor\TrackComposer;
use App\Tracks\Editor\TrackSlicer;
use App\Tracks\TrackParseException;
use Illuminate\Support\Facades\DB;

/**
 * Muda onde acabam os dias de uma rota que já existe. As etapas em que nada
 * mudou ficam com o mesmo trilho; as outras ganham um novo, com o crédito aos
 * trilhos de onde vêm. Os antigos não são apagados (podem estar noutras rotas).
 *
 * @phpstan-import-type Cut from StagePlanner
 */
class StageAdjuster
{
    public function __construct(
        private readonly TrackSlicer $slicer,
        private readonly TrackComposer $composer,
        private readonly StopPlacer $placer,
    ) {}

    public function line(Itinerary $itinerary): RouteLine
    {
        return RouteLine::fromStages($itinerary->stages()->with('track')->get(), $this->slicer);
    }

    /**
     * Os fins de etapa de agora e os nomes das pontas, tirados dos nomes
     * das etapas ("Porto → Barcelos").
     *
     * @return array{start: string, end: string, cuts: list<array{distance_m: float, name: string, fixed: bool}>}
     */
    public function current(RouteLine $line): array
    {
        $ends = array_map(
            fn (array $piece) => LegReshaper::ends($piece['leg']->name ?? $piece['track']->name),
            $line->pieces,
        );
        $fixed = $line->fixedEnds();
        $cuts = [];

        for ($i = 1, $n = count($line->pieces); $i < $n; $i++) {
            $distance = $line->pieces[$i]['start'];
            $cuts[] = [
                'distance_m' => round($distance, 1),
                'name' => mb_substr($ends[$i - 1][1] ?? $ends[$i][0] ?? StagePlanner::markName($distance), 0, StagePlanner::MAX_NAME),
                'fixed' => in_array($distance, $fixed, true),
            ];
        }

        return [
            'start' => mb_substr($ends[0][0] ?? 'Início', 0, StagePlanner::MAX_NAME),
            'end' => mb_substr($ends[count($ends) - 1][1] ?? 'Fim', 0, StagePlanner::MAX_NAME),
            'cuts' => $cuts,
        ];
    }

    /**
     * @param  list<Cut>  $cuts  fins de etapa, por ordem
     *
     * @throws TrackParseException
     */
    public function adjust(User $user, Itinerary $itinerary, string $version, array $cuts, string $startName, string $endName): void
    {
        DB::transaction(function () use ($user, $itinerary, $version, $cuts, $startName, $endName) {
            // Dois pedidos ao mesmo tempo: o segundo espera e vê que a versão mudou.
            Itinerary::query()->whereKey($itinerary->id)->lockForUpdate()->first();
            $line = $this->line($itinerary);

            if ($line->version() !== $version) {
                throw new TrackParseException('As etapas desta rota mudaram entretanto. Recarrega a página e tenta outra vez.');
            }

            $stages = $this->plan($line, $cuts, $startName, $endName);
            $legs = $this->assignLegs($line, $stages);
            $order = $this->order($itinerary, $line, $stages, $legs);

            foreach ($stages as $i => $stage) {
                $track = $stage['same'] ?? $this->composer->composeSlices(
                    $user,
                    $line->slices($stage['from'], $stage['to'], $this->slicer),
                    [
                        'name' => "{$itinerary->name} · {$stage['name']}",
                        'activity_type' => $itinerary->activity_type->value,
                        'visibility' => $itinerary->visibility->forTracks()->value,
                    ],
                );

                $legs[$i] ??= new ItineraryTrack(['kind' => ItineraryTrack::KIND_STAGE, 'position' => 0]);
                $legs[$i]->fill(['track_id' => $track->id, 'name' => $stage['name']]);
                $itinerary->legs()->save($legs[$i]);
            }

            $this->removeUnused($line, $stages, $legs);

            // Primeiro as posições novas; o renumber trata dos dias.
            foreach ($order as $position => $item) {
                $leg = is_int($item) ? $legs[$item] : $item;
                $leg?->forceFill(['position' => $position + 1])->save();
            }

            $itinerary->renumber();
            $this->placer->place($itinerary);
        });
    }

    /**
     * As etapas novas: de onde a onde, o nome e, se nada mudou, o trilho que já tinham.
     *
     * @param  list<Cut>  $cuts
     * @return non-empty-list<array{from: float, to: float, name: string, same: Track|null, piece: int|null}>
     */
    private function plan(RouteLine $line, array $cuts, string $startName, string $endName): array
    {
        $total = $line->profile->distanceM();

        foreach ($line->fixedEnds() as $fixed) {
            if (array_filter($cuts, fn (array $cut) => abs($cut['distance_m'] - $fixed) < 1) === []) {
                throw new TrackParseException('Há etapas que não começam onde a anterior acaba: esse fim de dia não pode mudar.');
            }
        }

        $current = $this->current($line);
        $names = [$current['start'], ...array_column($current['cuts'], 'name'), $current['end']];
        $stages = [];
        $from = 0.0;
        $fromName = $startName;

        foreach ([...$cuts, ['distance_m' => $total, 'name' => $endName]] as $cut) {
            $to = $cut['distance_m'];
            $same = null;

            foreach ($line->pieces as $j => $piece) {
                if (abs($piece['start'] - $from) < 1 && abs($piece['end'] - $to) < 1) {
                    $same = $j;
                }
            }

            // Uma etapa curta que já lá estava pode ficar; uma nova não.
            if ($same === null && $to - $from < StagePlanner::MIN_STAGE_M - 1) {
                throw new TrackParseException('Cada etapa tem de ter pelo menos 500 m.');
            }

            $piece = $same === null ? null : $line->pieces[$same];
            $renamed = $same === null || $names[$same] !== $fromName || $names[$same + 1] !== $cut['name'];

            $stages[] = [
                'from' => $from,
                'to' => $to,
                'name' => $renamed ? "{$fromName} → {$cut['name']}" : ($piece['leg']->name ?? $piece['track']->name),
                'same' => $piece['track'] ?? null,
                'piece' => $same,
            ];
            $from = $to;
            $fromName = $cut['name'];
        }

        return $stages;
    }

    /**
     * Que etapa antiga continua em cada etapa nova (a que tem mais caminho em
     * comum), para as notas do feed e as variantes ficarem no sítio.
     *
     * @param  non-empty-list<array{from: float, to: float, name: string, same: Track|null, piece: int|null}>  $stages
     * @return array<int, ItineraryTrack|null>
     */
    private function assignLegs(RouteLine $line, array $stages): array
    {
        $legs = array_fill(0, count($stages), null);
        $pairs = [];

        foreach ($stages as $i => $stage) {
            foreach ($line->pieces as $j => $piece) {
                $shared = min($stage['to'], $piece['end']) - max($stage['from'], $piece['start']);
                if ($shared > 1) {
                    // Arredondado: partes iguais desempatam pela primeira.
                    $pairs[] = [$stage['piece'] === $j ? INF : round($shared, -1), $i, $j];
                }
            }
        }

        usort($pairs, fn (array $a, array $b) => $b[0] <=> $a[0]);
        $used = [];

        foreach ($pairs as [, $i, $j]) {
            if ($legs[$i] === null && ! isset($used[$j])) {
                $legs[$i] = $line->pieces[$j]['leg'];
                $used[$j] = true;
            }
        }

        return $legs;
    }

    /**
     * Ordem final: índices de etapas novas e variantes. Cada variante fica a
     * seguir à etapa nova onde está a etapa que vinha antes dela.
     *
     * @param  non-empty-list<array{from: float, to: float, name: string, same: Track|null, piece: int|null}>  $stages
     * @param  array<int, ItineraryTrack|null>  $legs
     * @return list<int|ItineraryTrack>
     */
    private function order(Itinerary $itinerary, RouteLine $line, array $stages, array $legs): array
    {
        /** @var array<int, list<ItineraryTrack>> $after */
        $after = [];
        $anchor = -1;

        foreach ($itinerary->legs()->get() as $leg) {
            if ($leg->kind === ItineraryTrack::KIND_STAGE) {
                $anchor = $this->stageOf($leg, $line, $stages, $legs);
            } else {
                $after[$anchor][] = $leg;
            }
        }

        $order = $after[-1] ?? [];
        foreach (array_keys($stages) as $i) {
            $order = [...$order, $i, ...($after[$i] ?? [])];
        }

        return $order;
    }

    /**
     * Etapas que deixaram de existir: o que tinham passa para a etapa nova que ficou com o meio delas.
     *
     * @param  non-empty-list<array{from: float, to: float, name: string, same: Track|null, piece: int|null}>  $stages
     * @param  array<int, ItineraryTrack|null>  $legs
     */
    private function removeUnused(RouteLine $line, array $stages, array $legs): void
    {
        $kept = array_map(fn (?ItineraryTrack $leg) => $leg?->id, $legs);

        foreach ($line->pieces as $piece) {
            if (in_array($piece['leg']->id, $kept, true)) {
                continue;
            }

            $heir = $legs[$this->stageOf($piece['leg'], $line, $stages, $legs)];
            $piece['leg']->entries()->update(['itinerary_track_id' => $heir?->id]);
            $piece['leg']->stops()->update(['itinerary_track_id' => $heir?->id]);
            $piece['leg']->alternatives()->update(['alternative_to_id' => $heir?->id]);
            $piece['leg']->delete();
        }
    }

    /**
     * Índice da etapa nova onde continua uma etapa antiga.
     *
     * @param  non-empty-list<array{from: float, to: float, name: string, same: Track|null, piece: int|null}>  $stages
     * @param  array<int, ItineraryTrack|null>  $legs
     */
    private function stageOf(ItineraryTrack $old, RouteLine $line, array $stages, array $legs): int
    {
        foreach ($legs as $i => $leg) {
            if ($leg?->id === $old->id) {
                return $i;
            }
        }

        foreach ($line->pieces as $piece) {
            if ($piece['leg']->id === $old->id) {
                $middle = ($piece['start'] + $piece['end']) / 2;
                foreach ($stages as $i => $stage) {
                    if ($middle <= $stage['to']) {
                        return $i;
                    }
                }
            }
        }

        return count($stages) - 1;
    }
}
