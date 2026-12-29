import type { ItineraryDetail, Leg } from './types';

/** O dia (1, 2, 3...) em que se vai, se a rota já começou, se está toda feita e se a pessoa a terminou, mesmo com dias por fazer. */
export type RouteProgress = { started: boolean; day: number; finished: boolean; ended: boolean; doneMeters: number };

type Detail = Pick<ItineraryDetail, 'data' | 'meta'>;

export function stagesOf(detail: Detail): Leg[] {
    return detail.data.legs.filter((leg) => leg.kind === 'stage');
}

/** O primeiro dia: quando a pessoa (ou o dono) partiu ou, antes disso, quando se conta partir. */
export function departure(detail: Detail, userId: number | undefined): Date | null {
    const crew = detail.meta.crew ?? [];
    const started = (crew.find((m) => m.user.id === userId) ?? crew.find((m) => m.owner))?.started_at;
    if (started) {
        return midnight(new Date(started));
    }

    return detail.data.starts_on ? new Date(`${detail.data.starts_on}T00:00:00`) : null;
}

/** Mesma regra do servidor (`App\Itineraries\RouteToday`): depois do último dia feito ou, sem nada feito, o do calendário. */
export function progress(detail: Detail, userId: number | undefined, now = new Date()): RouteProgress {
    const stages = stagesOf(detail);
    const done = detail.meta.done;
    const last = Math.max(0, ...stages.filter((l) => done.some((d) => d.leg_id === l.id && d.done)).map((l) => l.day ?? 0));
    const from = departure(detail, userId);
    const elapsed = from === null ? -1 : daysBetween(from, midnight(now));

    return {
        started: last > 0 || elapsed >= 0,
        day: Math.min(stages.length, last > 0 ? last + 1 : Math.max(0, elapsed) + 1),
        finished: stages.length > 0 && last === stages.length,
        ended: (detail.meta.crew ?? []).some((m) => m.user.id === userId && m.ended_at),
        doneMeters: done.reduce((sum, d) => sum + d.distance_m, 0),
    };
}

export function dateOfDay(from: Date | null, day: number | null): Date | null {
    return from === null || day === null ? null : new Date(from.getFullYear(), from.getMonth(), from.getDate() + day - 1);
}

function midnight(date: Date): Date {
    return new Date(date.getFullYear(), date.getMonth(), date.getDate());
}

function daysBetween(from: Date, to: Date): number {
    // Arredonda por causa da mudança da hora.
    return Math.round((to.getTime() - from.getTime()) / (24 * 3600 * 1000));
}
