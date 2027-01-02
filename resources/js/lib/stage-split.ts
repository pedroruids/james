import { travelMinutes } from '@/lib/itinerary';
import type { TravelMode } from '@/types';

/** Ponto do trilho: lon, lat, altitude, metros desde o início, subida acumulada. */
export type TrackSample = [number, number, number | null, number, number];

/** Fim de uma etapa. */
export type StageCut = {
    distance_m: number;
    name: string;
    /** Onde o nome se aplica; longe daí passa a "km X". Null se foi escrito agora. */
    named_at: number | null;
    /** O nome desse sítio, para voltar a ele. */
    place: string;
    /** Já se escolheu onde dormir: "Equilibrar" não mexe neste. */
    chosen: boolean;
    /** A etapa seguinte começa noutro sítio: não pode mudar. */
    fixed: boolean;
    /** Sítio (POI) onde se escolheu dormir: entra no plano dos dias. */
    poi_id: number | null;
};

export type Lodging = {
    id: number;
    name: string;
    category: string;
    lat: number;
    lon: number;
    /** Metros desde o início do trilho. */
    distance_m: number;
    /** Metros até ao trilho. */
    offset_m: number;
};

export type SplitPlan = {
    mode: TravelMode;
    days: number;
    cuts: { distance_m: number; name: string; fixed?: boolean }[];
};

/** Cores alternadas, para se ver onde acaba uma etapa e começa a outra. */
export const stageColors = ['#1e4634', '#5fa37c'] as const;

export function stageColor(index: number): string {
    return stageColors[index % 2];
}

export function totalDistance(samples: TrackSample[]): number {
    return samples[samples.length - 1][3];
}

/** O trilho a `distance` metros do início (interpolado). */
export function sampleAt(
    samples: TrackSample[],
    distance: number,
): TrackSample {
    const i = Math.min(
        Math.max(1, firstIndexFrom(samples, distance)),
        samples.length - 1,
    );
    const a = samples[i - 1];
    const b = samples[i];
    const t =
        b[3] > a[3]
            ? Math.min(1, Math.max(0, (distance - a[3]) / (b[3] - a[3])))
            : 0;
    const mix = (from: number, to: number) => from + (to - from) * t;

    return [
        mix(a[0], b[0]),
        mix(a[1], b[1]),
        a[2] === null || b[2] === null ? null : mix(a[2], b[2]),
        mix(a[3], b[3]),
        mix(a[4], b[4]),
    ];
}

/** Linha [lon, lat] entre dois pontos do trilho. */
export function lineBetween(
    samples: TrackSample[],
    from: number,
    to: number,
): [number, number][] {
    const inside: TrackSample[] = [];

    for (
        let i = firstIndexFrom(samples, from);
        i < samples.length && samples[i][3] < to;
        i++
    ) {
        inside.push(samples[i]);
    }

    return [sampleAt(samples, from), ...inside, sampleAt(samples, to)].map(
        ([lon, lat]) => [lon, lat],
    );
}

/**
 * Metros do ponto do trilho mais perto de [lon, lat], só entre `from` e `to`:
 * num trilho que passa duas vezes no mesmo sítio não salta para a outra passagem.
 */
export function nearestDistance(
    samples: TrackSample[],
    [lon, lat]: [number, number],
    from: number,
    to: number,
): number {
    const scale = Math.cos((lat * Math.PI) / 180);
    let best = from;
    let bestGap = Infinity;
    const start = Math.max(1, firstIndexFrom(samples, from));

    for (let i = start; i < samples.length && samples[i - 1][3] <= to; i++) {
        const a = samples[i - 1];
        const b = samples[i];
        const dx = (b[0] - a[0]) * scale;
        const dy = b[1] - a[1];
        const px = (lon - a[0]) * scale;
        const py = lat - a[1];
        const length = dx * dx + dy * dy;
        const t =
            length > 0
                ? Math.min(1, Math.max(0, (px * dx + py * dy) / length))
                : 0;
        const gap = (px - dx * t) ** 2 + (py - dy * t) ** 2;

        if (gap < bestGap) {
            bestGap = gap;
            best = a[3] + (b[3] - a[3]) * t;
        }
    }

    return Math.min(to, Math.max(from, best));
}

/** Entre que distâncias pode andar um fim de etapa sem passar pelos vizinhos. */
export function cutRange(
    cuts: { distance_m: number }[],
    index: number,
    total: number,
    minStage: number,
): [number, number] {
    return [
        (cuts[index - 1]?.distance_m ?? 0) + minStage,
        (cuts[index + 1]?.distance_m ?? total) - minStage,
    ];
}

export function markName(distance: number): string {
    return `km ${(distance / 1000).toFixed(1).replace('.', ',')}`;
}

/** Um fim de etapa a esta distância (m) de um sítio para dormir é nesse sítio. */
const SAME_PLACE_M = 30;

/** O nome de um sítio mantém-se se o fim da etapa só mudar até isto (m). */
const NAME_REACH_M = 1000;

export function isAt(cut: StageCut, lodging: Lodging): boolean {
    return Math.abs(cut.distance_m - lodging.distance_m) <= SAME_PLACE_M;
}

export function cutsFromPlan(plan: SplitPlan): StageCut[] {
    return plan.cuts.map((cut) => ({
        distance_m: cut.distance_m,
        name: cut.name,
        named_at: cut.distance_m,
        place: cut.name,
        chosen: false,
        fixed: cut.fixed ?? false,
        poi_id: null,
    }));
}

export function newCut(distance: number): StageCut {
    const name = markName(distance);

    return {
        distance_m: distance,
        name,
        named_at: distance,
        place: name,
        chosen: false,
        fixed: false,
        poi_id: null,
    };
}

export function moveCut(cut: StageCut, distance: number): StageCut {
    const moved = {
        ...cut,
        distance_m: distance,
        chosen: false,
        poi_id: null,
    };

    if (cut.named_at === null) {
        return moved;
    }

    const isMark = cut.place.startsWith('km ');
    const near = Math.abs(distance - cut.named_at) <= NAME_REACH_M;

    return { ...moved, name: near && !isMark ? cut.place : markName(distance) };
}

export function sleepAt(cut: StageCut, lodging: Lodging): StageCut {
    return {
        ...cut,
        distance_m: lodging.distance_m,
        name: lodging.name,
        named_at: lodging.distance_m,
        place: lodging.name,
        chosen: true,
        poi_id: lodging.id,
    };
}

/**
 * Dormir num sítio qualquer do trilho: muda para lá o fim de etapa mais
 * próximo que possa. Devolve a lista igual se nenhum puder.
 */
export function sleepAtNearest(
    cuts: StageCut[],
    lodging: Lodging,
    total: number,
    minStage: number,
): StageCut[] {
    let best = -1;

    cuts.forEach((cut, i) => {
        const [from, to] = cutRange(cuts, i, total, minStage);

        if (
            !cut.fixed &&
            lodging.distance_m >= from &&
            lodging.distance_m <= to &&
            (best < 0 ||
                Math.abs(cut.distance_m - lodging.distance_m) <
                    Math.abs(cuts[best].distance_m - lodging.distance_m))
        ) {
            best = i;
        }
    });

    return best < 0
        ? cuts
        : cuts.map((cut, i) => (i === best ? sleepAt(cut, lodging) : cut));
}

/** Parte do esforço de um dia que se ganha ou perde para acabar onde se dorme. */
const SNAP = 0.15;

/**
 * Reparte os outros dias por igual (em tempo estimado) entre os sítios onde já
 * se escolheu dormir, e acaba-os perto de onde dormir, como o StagePlanner.
 */
export function balanceCuts(
    samples: TrackSample[],
    cuts: StageCut[],
    lodgings: Lodging[],
    mode: TravelMode,
    minStage: number,
): StageCut[] {
    const total = totalDistance(samples);
    const effort = (distance: number) =>
        travelMinutes(distance, sampleAt(samples, distance)[4], mode);
    const kept = (cut: StageCut) => cut.chosen || cut.fixed;
    const result: StageCut[] = [];

    for (let i = 0; i < cuts.length; i++) {
        if (kept(cuts[i])) {
            result.push(cuts[i]);
            continue;
        }

        const from = result[result.length - 1]?.distance_m ?? 0;
        let next = i;

        while (next < cuts.length && !kept(cuts[next])) {
            next++;
        }

        const until = cuts[next]?.distance_m ?? total;
        const days = next - i + 1;
        const daily = (effort(until) - effort(from)) / days;
        const target = effort(from) + daily;
        const earliest = from + minStage;
        const latest = until - minStage * (days - 1);
        const ideal = Math.max(
            earliest,
            Math.min(latest, distanceAtEffort(effort, target, from, until)),
        );
        const lodging = lodgings
            .filter((l) => l.distance_m >= earliest && l.distance_m <= latest)
            .map((l) => ({ l, gap: Math.abs(effort(l.distance_m) - target) }))
            .filter(({ gap }) => gap <= daily * SNAP)
            .sort((a, b) => a.gap - b.gap)[0]?.l;

        result.push(
            lodging
                ? {
                      ...sleepAt(cuts[i], lodging),
                      chosen: false,
                      poi_id: null,
                  }
                : newCut(ideal),
        );
    }

    return result;
}

export function distanceAtEffort(
    effort: (distance: number) => number,
    target: number,
    from: number,
    to: number,
): number {
    let low = from;
    let high = to;

    while (high - low > 1) {
        const middle = (low + high) / 2;

        if (effort(middle) < target) {
            low = middle;
        } else {
            high = middle;
        }
    }

    return (low + high) / 2;
}

function firstIndexFrom(samples: TrackSample[], distance: number): number {
    let low = 0;
    let high = samples.length - 1;

    while (low < high) {
        const middle = (low + high) >> 1;

        if (samples[middle][3] < distance) {
            low = middle + 1;
        } else {
            high = middle;
        }
    }

    return low;
}
