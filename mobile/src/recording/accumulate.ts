import { distance } from '@/lib/geo';

import type { Activity, RecordedPoint } from './types';

export type Fix = {
    lat: number;
    lon: number;
    elevation: number | null;
    accuracy: number | null;
    time: number;
};

const MAX_ACCURACY_M = 40;
const MIN_STEP_M = 4;
/** 40 m/s (144 km/h): mais do que isto é um salto do GPS. */
const MAX_SPEED = 40;
const ELEVATION_STEP_M = 5;

/**
 * Junta posições do GPS à gravação: deita fora as imprecisas e os saltos e soma
 * distância e subida. Não altera `activity`, devolve uma nova.
 */
export function accumulate(activity: Activity, fixes: Fix[]): { activity: Activity; points: RecordedPoint[] } {
    const next = { ...activity };
    const points: RecordedPoint[] = [];

    for (const fix of fixes) {
        if (fix.accuracy !== null && fix.accuracy > MAX_ACCURACY_M) {
            continue;
        }
        // Posições guardadas em cache, de antes de começar ou de retomar.
        if (next.resumedAt === null || fix.time < next.resumedAt - 2000) {
            continue;
        }

        if (next.last) {
            const seconds = (fix.time - next.last.time) / 1000;
            const step = distance([next.last.lon, next.last.lat], [fix.lon, fix.lat]);

            if (seconds <= 0 || step < MIN_STEP_M || step / seconds > MAX_SPEED) {
                continue;
            }

            next.distance += step;
        }

        if (fix.elevation !== null) {
            const change = next.elevationRef === null ? 0 : fix.elevation - next.elevationRef;
            if (next.elevationRef === null || Math.abs(change) >= ELEVATION_STEP_M) {
                next.gain += Math.max(0, change);
                next.elevationRef = fix.elevation;
            }
        }

        next.last = { lat: fix.lat, lon: fix.lon, elevation: fix.elevation, time: fix.time };
        next.points += 1;
        points.push({ segment: next.segment, lat: fix.lat, lon: fix.lon, elevation: fix.elevation, time: fix.time });
    }

    return { activity: next, points };
}

/** Segundos a gravar, sem as pausas. */
export function activeSeconds(activity: Activity, now = Date.now()): number {
    return (activity.activeMs + (activity.resumedAt === null ? 0 : Math.max(0, now - activity.resumedAt))) / 1000;
}

export function pauseAt(activity: Activity, now: number): Activity {
    return {
        ...activity,
        status: 'paused',
        activeMs: activeSeconds(activity, now) * 1000,
        resumedAt: null,
        // A deslocação durante a pausa não conta.
        last: null,
        segment: activity.segment + 1,
    };
}
