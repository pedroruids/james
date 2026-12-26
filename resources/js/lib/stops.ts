import type { ItineraryStop, PoiGroup, StopKind } from '@/types';
import { poiGroups } from '@/lib/itinerary';

const color = (group: PoiGroup) =>
    poiGroups.find((g) => g.key === group)!.color;

/** Para que se para em cada sítio, com a cor do grupo de POIs. */
export const stopKinds: {
    kind: StopKind;
    group: PoiGroup;
    title: string;
    action: string;
    color: string;
}[] = [
    {
        kind: 'sleep',
        group: 'dormir',
        title: 'Dormir',
        action: 'Dormir aqui',
        color: color('dormir'),
    },
    {
        kind: 'eat',
        group: 'comer',
        title: 'Comer',
        action: 'Comer aqui',
        color: color('comer'),
    },
    {
        kind: 'visit',
        group: 'ver',
        title: 'Visitar',
        action: 'Visitar',
        color: color('ver'),
    },
];

/** Uma farmácia ou uma oficina também se marca como paragem. */
export function kindFor(group: PoiGroup) {
    return stopKinds.find((k) => k.group === group) ?? stopKinds[2];
}

export function stopColor(kind: StopKind): string {
    return stopKinds.find((k) => k.kind === kind)!.color;
}

/** AAAA-MM-DD mais `days` dias. */
export function addDays(date: string, days: number): string {
    const [y, m, d] = date.split('-').map(Number);

    return new Date(Date.UTC(y, m - 1, d + days)).toISOString().slice(0, 10);
}

export function shortDate(date: string): string {
    const [y, m, d] = date.split('-').map(Number);

    return new Date(y, m - 1, d).toLocaleDateString('pt-PT', {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    });
}

export function bookingLabel(stop: ItineraryStop): string | null {
    if (stop.booking === 'done') {
        return 'reservado';
    }

    return stop.booking === 'todo' ? 'por reservar' : null;
}

/** O site de um POI vem de fora: só se abre se for mesmo um endereço web. */
export function webUrl(value: string | null): string | null {
    if (!value) {
        return null;
    }

    try {
        const url = new URL(
            /^[a-z][a-z0-9+.-]*:/i.test(value) ? value : `https://${value}`,
        );

        return ['http:', 'https:'].includes(url.protocol) ? url.href : null;
    } catch {
        return null;
    }
}
