import { travelMinutes } from '@/lib/itinerary';
import { distanceAtEffort, sampleAt } from '@/lib/stage-split';
import type { TrackSample } from '@/lib/stage-split';
import type { Ebike, EbikeAssist } from '@/types';

/**
 * O que a bateria gasta, por quilómetro e por metro de subida, para ~110 kg de
 * pessoa, bicicleta e carga. É uma estimativa, em linha com os testes: cerca de
 * 10 Wh/km com ajuda média em terreno ondulado, perto de 2000 m de subida com
 * 800 Wh na ajuda máxima, e o dobro do alcance em Eco.
 */
const USE: Record<EbikeAssist, { perKm: number; perClimbedM: number }> = {
    eco: { perKm: 4, perClimbedM: 0.16 },
    tour: { perKm: 6, perClimbedM: 0.24 },
    turbo: { perKm: 8, perClimbedM: 0.32 },
};

export const assistLevels: { value: EbikeAssist; label: string }[] = [
    { value: 'eco', label: 'Pouca (Eco)' },
    { value: 'tour', label: 'Média (Tour)' },
    { value: 'turbo', label: 'Muita (Turbo)' },
];

export const defaultEbike: Ebike = { battery_wh: 500, assist: 'tour' };

/** Limites da bateria (Wh), como em `App\Itineraries\Ebike`. */
export const MIN_BATTERY_WH = 100;
export const MAX_BATTERY_WH = 5000;

/** A partir desta parte da bateria, o frio, o vento ou a carga podem esgotá-la. */
const TIGHT = 0.85;

export type BatteryLevel = 'ok' | 'tight' | 'over';

/** Parte da bateria que se gasta (1 = toda). */
export function batteryShare(
    ebike: Ebike,
    distanceM: number,
    gainM: number | null,
): number {
    const { perKm, perClimbedM } = USE[ebike.assist];

    return (
        ((distanceM / 1000) * perKm + Math.max(0, gainM ?? 0) * perClimbedM) /
        ebike.battery_wh
    );
}

export function batteryLevel(share: number): BatteryLevel {
    return share > 1 ? 'over' : share > TIGHT ? 'tight' : 'ok';
}

export function batteryPercent(share: number): string {
    return `${Math.round(share * 100)}%`;
}

/** Enquanto se escreve a capacidade, ainda não há contas a fazer. */
export function isComplete(ebike: Ebike | null): ebike is Ebike {
    return (
        ebike !== null &&
        ebike.battery_wh >= MIN_BATTERY_WH &&
        ebike.battery_wh <= MAX_BATTERY_WH
    );
}

/** Parte da bateria que se gasta entre dois pontos do trilho. */
export function shareBetween(
    ebike: Ebike,
    samples: TrackSample[],
    from: number,
    to: number,
): number {
    return batteryShare(
        ebike,
        to - from,
        sampleAt(samples, to)[4] - sampleAt(samples, from)[4],
    );
}

/** Onde (m) a bateria acaba, saindo de `from` com ela cheia; null se chega a `to`. */
export function emptyAt(
    ebike: Ebike,
    samples: TrackSample[],
    from: number,
    to: number,
): number | null {
    return shareBetween(ebike, samples, from, to) <= 1
        ? null
        : distanceAtEffort(
              (distance) => shareBetween(ebike, samples, from, distance),
              1,
              from,
              to,
          );
}

/** Fins dos dias com o mesmo esforço, como o servidor os reparte (sem contar com onde se dorme). */
export function evenEnds(
    samples: TrackSample[],
    from: number,
    to: number,
    days: number,
): number[] {
    const start = sampleAt(samples, from)[4];
    const effort = (distance: number) =>
        travelMinutes(
            distance - from,
            sampleAt(samples, distance)[4] - start,
            'bike',
        );
    const daily = effort(to) / days;

    return Array.from({ length: days }, (_, i) =>
        i === days - 1
            ? to
            : distanceAtEffort(effort, daily * (i + 1), from, to),
    );
}

/** Quanto se gasta em cada dia, sabendo onde acabam. */
export function dailyShares(
    ebike: Ebike,
    samples: TrackSample[],
    from: number,
    ends: number[],
): number[] {
    return ends.map((end, i) =>
        shareBetween(ebike, samples, ends[i - 1] ?? from, end),
    );
}

/**
 * Em quantos dias iguais (pelo menos `atLeast`) a bateria chega com folga para
 * todos, mesmo que um fim de dia ande um pouco para se dormir; null se em nenhum.
 */
export function daysThatFit(
    ebike: Ebike,
    samples: TrackSample[],
    from: number,
    to: number,
    atLeast: number,
    maxDays: number,
): number | null {
    for (let days = Math.max(1, atLeast); days <= maxDays; days++) {
        const shares = dailyShares(
            ebike,
            samples,
            from,
            evenEnds(samples, from, to, days),
        );

        if (shares.every((share) => batteryLevel(share) === 'ok')) {
            return days;
        }
    }

    return null;
}
