import { useEffect, useMemo, useState } from 'react';
import type { PlaceLayer, Point } from '@/hooks/use-place-dots';
import { poiGroups } from '@/lib/itinerary';
import { xsrfToken } from '@/lib/xsrf';
import type { NearbyPlace, PoiGroup, StopKind } from '@/types';

/** Um sítio que já está na lista do trilho ou da rota. */
export type ListedPlace = {
    key: string;
    name: string;
    /** Ex.: "Comer · km 5,6". */
    detail: string;
    color: string;
    lat: number | null;
    lon: number | null;
    poiId: number | null;
    /** Ex.: o dia da rota. */
    section?: string;
    href?: string;
    remove?: () => void;
};

export type NewPlace = { kind: StopKind } & (
    | { poi_id: number }
    | { name: string; lat: number; lon: number }
);

/** Onde se procura: o trilho, ou um dia da rota. */
export type PlaceSource = {
    key: string | number;
    nearbyUrl: string;
    /** POST: vai buscar ao OpenStreetMap os que faltam. */
    searchUrl: string;
};

type Mode = 'closed' | 'search' | 'manual';
type Status = 'loading' | 'searching' | 'failed' | 'ready';
type Found = { key: string | number; status: Status; places: NearbyPlace[] };
type Answer = { places: NearbyPlace[]; complete: boolean };

const NOTHING: NearbyPlace[] = [];

/**
 * O que a lista de sítios e o mapa partilham: os que estão na lista, as
 * sugestões perto do trilho, o que está em foco e o local que se está a marcar.
 */
export function usePlaceFinder(
    listed: ListedPlace[],
    source: PlaceSource | null,
) {
    const [mode, setMode] = useState<Mode>('closed');
    const [group, setGroup] = useState<PoiGroup | null>(null);
    const [focus, setFocus] = useState<
        (Point & { key: string; name: string }) | null
    >(null);
    const [point, setPoint] = useState<Point | null>(null);
    const [found, setFound] = useState<Found | null>(null);
    const [attempt, setAttempt] = useState(0);

    const { key, nearbyUrl, searchUrl } = source ?? {};
    const searching = mode === 'search';
    useEffect(() => {
        if (!searching || !nearbyUrl || !searchUrl || key === undefined) {
            return;
        }

        const controller = new AbortController();
        const { signal } = controller;
        const show = (status: Status, places: NearbyPlace[]) => {
            if (!signal.aborted) {
                setFound({ key, status, places });
            }
        };

        void (async () => {
            let places: NearbyPlace[] = [];

            try {
                const known = await ask(nearbyUrl, signal);
                places = known.places;

                if (!known.complete) {
                    show('searching', places);
                    places = (await ask(searchUrl, signal, 'POST')).places;
                }

                show('ready', places);
            } catch {
                show('failed', places);
            }
        })();

        return () => controller.abort();
    }, [searching, key, nearbyUrl, searchUrl, attempt]);

    const current = found?.key === key ? found : null;
    const nearby = current?.places ?? NOTHING;
    const status: Status = current?.status ?? 'loading';

    const layer = useMemo((): PlaceLayer => {
        const chosen = new Set(listed.map((p) => p.poiId));
        const suggestions = searching
            ? nearby.filter(
                  (p) =>
                      (group === null || p.group === group) &&
                      !(p.poi_id !== null && chosen.has(p.poi_id)),
              )
            : [];

        return {
            dots: [
                ...suggestions.map((p) => ({
                    key: p.key,
                    lat: p.lat,
                    lon: p.lon,
                    color: groupColor(p.group),
                    chosen: false,
                })),
                ...listed.flatMap(({ key, lat, lon, color }) =>
                    lat === null || lon === null
                        ? []
                        : [{ key, lat, lon, color, chosen: true }],
                ),
            ],
            focus,
            point,
            onPick: (picked) => {
                const place =
                    listed.find((p) => p.key === picked) ??
                    nearby.find((p) => p.key === picked);

                if (place && place.lat !== null && place.lon !== null) {
                    setFocus({
                        key: place.key,
                        name: place.name,
                        lat: place.lat,
                        lon: place.lon,
                    });
                }
            },
            onPoint:
                mode === 'manual'
                    ? (at) => {
                          setPoint(at);
                          setFocus(null);
                      }
                    : undefined,
        };
    }, [listed, nearby, searching, group, focus, point, mode]);

    return {
        mode,
        setMode: (next: Mode) => {
            setMode(next);
            setPoint(null);
            setFocus(null);
        },
        group,
        setGroup,
        focus,
        /** Mostrar no mapa; o mesmo sítio outra vez volta a centrá-lo. */
        show: (
            place: Pick<ListedPlace, 'key' | 'name' | 'lat' | 'lon'> | null,
        ) =>
            setFocus(
                place && place.lat !== null && place.lon !== null
                    ? {
                          key: place.key,
                          name: place.name,
                          lat: place.lat,
                          lon: place.lon,
                      }
                    : null,
            ),
        point,
        setPoint,
        nearby,
        status,
        retry: () => {
            setFound(null);
            setAttempt((n) => n + 1);
        },
        layer,
    };
}

export type PlaceFinder = ReturnType<typeof usePlaceFinder>;

export function groupColor(group: PoiGroup): string {
    return poiGroups.find((g) => g.key === group)!.color;
}

async function ask(
    url: string,
    signal: AbortSignal,
    method: 'GET' | 'POST' = 'GET',
): Promise<Answer> {
    const response = await fetch(url, {
        method,
        signal,
        headers: {
            Accept: 'application/json',
            ...(method === 'POST' ? { 'X-XSRF-TOKEN': xsrfToken() } : {}),
        },
    });

    if (!response.ok) {
        throw new Error(`Sítios perto do trilho: ${response.status}`);
    }

    return (await response.json()) as Answer;
}
