import { useSyncExternalStore } from 'react';

import { api } from './api';
import type { RoutePoi } from './copilot';
import { boundsOf, growBounds } from './geo';
import { storage } from './storage';
import type { Coordinate, ItineraryDetail, Leg, PoiCollection, PoiFeature, Track } from './types';

/** O trilho ou a etapa que se está a seguir, com o que é preciso para andar sem rede. */
export type Follow = {
    trackId: number;
    name: string;
    /** "CAMINHO PORTUGUÊS CENTRAL · ETAPA 4/11", ou null num trilho solto. */
    context: string | null;
    itinerarySlug: string | null;
    legId: number | null;
    /** O dia da etapa, para lá guardar o que se gravar. */
    day?: number | null;
    /** Quem segue faz esta rota: a gravação fica no dia. */
    mine?: boolean;
    activityType: string;
    line: Coordinate[];
    /** Medidas do servidor, para serem iguais às da ficha do trilho. */
    distance: number;
    gain: number;
    pois: Omit<RoutePoi, 'along' | 'detour'>[];
    /** Os sítios à volta já estão no telemóvel. */
    poisReady: boolean;
};

const KEY = 'follow';
let current: Follow | null | undefined;
const listeners = new Set<() => void>();

export function getFollow(): Follow | null {
    if (current === undefined) {
        current = storage.get<Follow>(KEY);
    }

    return current;
}

export function setFollow(follow: Follow | null): void {
    current = follow;
    if (follow) {
        storage.set(KEY, follow);
    } else {
        storage.remove(KEY);
    }
    listeners.forEach((listener) => listener());
}

export function useFollow(): Follow | null {
    return useSyncExternalStore(
        (listener) => {
            listeners.add(listener);

            return () => listeners.delete(listener);
        },
        getFollow,
        getFollow,
    );
}

export function toPoi(feature: PoiFeature): Follow['pois'][number] {
    const { id, name, category, category_name, group, stamps } = feature.properties;

    return { id, name, category, categoryName: category_name, group, stamps, lngLat: feature.geometry.coordinates };
}

/**
 * Sítios à volta de uma linha. A API devolve até 1000 por caixa, por isso as
 * linhas compridas pedem-se aos bocados.
 */
export async function poisAlong(line: Coordinate[]): Promise<Follow['pois']> {
    const found = new Map<number, Follow['pois'][number]>();
    const pieces = Math.min(8, Math.max(1, Math.ceil(line.length / 400)));
    const size = Math.ceil(line.length / pieces);

    for (let i = 0; i < line.length; i += size) {
        const box = boundsOf(line.slice(i, i + size + 1));
        if (box) {
            const bbox = growBounds(box, 1000).map((n) => n.toFixed(5)).join(',');
            const page = await api<PoiCollection>(`pois?bbox=${bbox}`);
            page.features.forEach((f) => found.set(f.id, toPoi(f)));
        }
    }

    return [...found.values()];
}

const poisKey = (trackId: number) => `cache:along:${trackId}`;

export function savePois(trackId: number, pois: Follow['pois']): void {
    storage.set(poisKey(trackId), pois);
}

export function savedPois(trackId: number): Follow['pois'] | null {
    return storage.get(poisKey(trackId));
}

/** Guarda no telemóvel os sítios à volta do trilho que se vai seguir. */
export async function downloadPois(follow: Follow): Promise<void> {
    let pois: Follow['pois'];
    try {
        pois = await poisAlong(follow.line);
        savePois(follow.trackId, pois);
    } catch (error) {
        const saved = savedPois(follow.trackId);
        if (!saved) {
            throw error;
        }
        pois = saved;
    }
    // Entretanto pode ter escolhido outro trilho.
    if (getFollow()?.trackId === follow.trackId) {
        setFollow({ ...follow, pois, poisReady: true });
    }
}

export function followTrack(track: Track): Follow {
    return {
        trackId: track.id,
        name: track.name,
        context: null,
        itinerarySlug: null,
        legId: null,
        activityType: track.activity_type,
        line: track.geometry?.coordinates ?? [],
        distance: track.distance_m,
        gain: track.elevation_gain_m ?? 0,
        pois: [],
        poisReady: false,
    };
}

export function followLeg(itinerary: ItineraryDetail['data'], leg: Leg, mine: boolean): Follow {
    const part = leg.day === null ? leg.label : `Etapa ${leg.day}/${itinerary.totals.stages}`;

    return {
        trackId: leg.track.id,
        name: leg.name,
        context: `${itinerary.name} · ${part}`,
        itinerarySlug: itinerary.slug,
        legId: leg.id,
        day: leg.day,
        mine,
        activityType: itinerary.activity_type,
        line: leg.track.geometry.coordinates,
        distance: leg.track.distance_m,
        gain: leg.track.elevation_gain_m ?? 0,
        pois: [],
        poisReady: false,
    };
}
