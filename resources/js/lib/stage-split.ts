import type { TravelMode } from '@/types';

/** Ponto do trilho: lon, lat, altitude, metros desde o início, subida acumulada. */
export type TrackSample = [number, number, number | null, number, number];

/** Fim de uma etapa. `auto`: o nome ainda é o sugerido, muda se o ponto mudar. */
export type StageCut = { distance_m: number; name: string; auto: boolean };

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
    cuts: { distance_m: number; name: string }[];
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
