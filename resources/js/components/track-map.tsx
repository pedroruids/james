import 'maplibre-gl/dist/maplibre-gl.css';
import * as maplibregl from 'maplibre-gl';
import type { GeoJSONSource } from 'maplibre-gl';
import { useEffect, useRef, useState } from 'react';
import { usePlaceDots } from '@/hooks/use-place-dots';
import type { PlaceLayer } from '@/hooks/use-place-dots';
import { PIN_LAYERS, useStartPins } from '@/hooks/use-start-pins';
import { attachHoverMarker } from '@/lib/map-hover';
import { createMap, hideBasemapRoutes, mapStyle } from '@/lib/map-style';
import type { Bbox, Track, TrackStart } from '@/types';

const PORTUGAL: Bbox = [-9.6, 36.9, -6.1, 42.2];
const DEFAULT_COLOR = '#e4572e';
const NO_STARTS: TrackStart[] = [];
const NO_TRACKS: Track[] = [];

/** Um trilho escolhido no mapa que fique mais pequeno do que isto (px) é aproximado. */
const MIN_VISIBLE_PX = 80;

type Props = {
    tracks: Track[];
    /** Cor de cada trilho, pela ordem de `tracks`. */
    colorOf?: (index: number) => string;
    onSelect?: (track: Track) => void;
    /** Ícones no início de trilhos que se podem escolher. */
    starts?: TrackStart[];
    /** Quando muda (ex.: outro filtro), o mapa enquadra os inícios. */
    startsKey?: string;
    onPickStart?: (id: number) => void;
    onPickGroup?: (ids: number[]) => void;
    /** Lista de sítios da página, com o que está em foco. */
    places?: PlaceLayer;
    className?: string;
};

export function TrackMap({
    tracks,
    colorOf,
    onSelect,
    starts = NO_STARTS,
    startsKey,
    onPickStart,
    onPickGroup,
    places,
    className,
}: Props) {
    const container = useRef<HTMLDivElement>(null);
    const mapRef = useRef<maplibregl.Map | null>(null);
    const [loaded, setLoaded] = useState(false);
    const fittedIds = useRef<number[]>([]);
    /** Trilhos escolhidos no próprio mapa: a vista não foge de onde se carregou. */
    const pickedHere = useRef(new Set<number>());
    const latest = useRef({ tracks, starts, onSelect });
    latest.current = { tracks, starts, onSelect };

    // Cria o mapa uma vez; os trilhos são atualizados no efeito abaixo.
    useEffect(() => {
        if (!container.current) {
            return;
        }

        const map = createMap({
            container: container.current,
            style: mapStyle,
            bounds:
                unionBbox(latest.current.tracks) ??
                startsBbox(latest.current.starts) ??
                PORTUGAL,
            fitBoundsOptions: { padding: 40, maxZoom: 15 },
        });

        if (!map) {
            return;
        }

        mapRef.current = map;
        hideBasemapRoutes(map);
        map.addControl(new maplibregl.NavigationControl(), 'top-right');
        map.addControl(new maplibregl.ScaleControl({ unit: 'metric' }));
        const detachHover = attachHoverMarker(map);

        map.on('load', () => {
            map.addSource('tracks', {
                type: 'geojson',
                data: { type: 'FeatureCollection', features: [] },
            });

            map.addLayer({
                id: 'tracks-casing',
                type: 'line',
                source: 'tracks',
                layout: { 'line-cap': 'round', 'line-join': 'round' },
                paint: { 'line-color': '#ffffff', 'line-width': 7 },
            });

            map.addLayer({
                id: 'tracks-line',
                type: 'line',
                source: 'tracks',
                layout: { 'line-cap': 'round', 'line-join': 'round' },
                paint: { 'line-color': ['get', 'color'], 'line-width': 4 },
            });

            map.on('click', 'tracks-line', (event) => {
                const pins = PIN_LAYERS.filter((id) => map.getLayer(id));

                // Os ícones ficam por cima das linhas.
                if (
                    map.queryRenderedFeatures(event.point, { layers: pins })
                        .length > 0
                ) {
                    return;
                }

                const id = event.features?.[0]?.properties?.id as
                    | number
                    | undefined;
                const track = latest.current.tracks.find((t) => t.id === id);

                if (track) {
                    latest.current.onSelect?.(track);
                }
            });

            map.on('mouseenter', 'tracks-line', () => {
                map.getCanvas().style.cursor = latest.current.onSelect
                    ? 'pointer'
                    : '';
            });
            map.on('mouseleave', 'tracks-line', () => {
                map.getCanvas().style.cursor = '';
            });

            // O contentor pode ter mudado de tamanho desde que o mapa nasceu.
            map.resize();
            setLoaded(true);
        });

        return () => {
            detachHover();
            map.remove();
            mapRef.current = null;
            fittedIds.current = [];
            setLoaded(false);
        };
    }, []);

    useEffect(() => {
        const map = mapRef.current;

        if (!loaded || !map) {
            return;
        }

        void map.getSource<GeoJSONSource>('tracks')?.setData({
            type: 'FeatureCollection',
            features: tracks.flatMap((t, index) =>
                t.geometry
                    ? [
                          {
                              type: 'Feature' as const,
                              id: t.id,
                              properties: {
                                  id: t.id,
                                  name: t.name,
                                  color: colorOf?.(index) ?? DEFAULT_COLOR,
                              },
                              geometry: t.geometry,
                          },
                      ]
                    : [],
            ),
        });

        // Enquadra quando entra um trilho; ao tirar um, a vista fica como está.
        const before = fittedIds.current;
        const added = tracks.filter((t) => !before.includes(t.id));
        const fromHere = added.filter((t) => pickedHere.current.has(t.id));
        const bounds =
            fromHere.length === 0
                ? unionBbox(tracks)
                : unionBbox(fromHere.filter((t) => isTiny(map, t)));
        fittedIds.current = tracks.map((t) => t.id);
        fromHere.forEach((t) => pickedHere.current.delete(t.id));

        if (added.length > 0 && bounds) {
            map.fitBounds(bounds, {
                padding: 40,
                maxZoom: 15,
                duration: before.length > 0 || fromHere.length > 0 ? 500 : 0,
            });
        }
    }, [tracks, colorOf, loaded]);

    useStartPins(mapRef, loaded, {
        starts,
        chosen: starts === NO_STARTS ? NO_TRACKS : tracks,
        onPick: (id) => {
            pickedHere.current.add(id);
            onPickStart?.(id);
        },
        onPickGroup: (ids) => {
            ids.forEach((id) => pickedHere.current.add(id));
            onPickGroup?.(ids);
        },
    });

    usePlaceDots(mapRef, loaded, places);

    const shownKey = useRef(startsKey);
    useEffect(() => {
        const bounds = startsBbox(latest.current.starts);

        if (loaded && shownKey.current !== startsKey) {
            shownKey.current = startsKey;

            if (bounds) {
                mapRef.current?.fitBounds(bounds, {
                    padding: 50,
                    maxZoom: 12,
                    duration: 500,
                });
            }
        }
    }, [startsKey, loaded]);

    return <div ref={container} className={className} />;
}

function startsBbox(starts: TrackStart[]): Bbox | null {
    if (starts.length === 0) {
        return null;
    }

    const lons = starts.map((s) => s.lon);
    const lats = starts.map((s) => s.lat);

    return [
        Math.min(...lons),
        Math.min(...lats),
        Math.max(...lons),
        Math.max(...lats),
    ];
}

function isTiny(map: maplibregl.Map, track: Track): boolean {
    if (!track.bbox) {
        return false;
    }

    const [west, south, east, north] = track.bbox;
    const a = map.project([west, south]);
    const b = map.project([east, north]);

    return Math.max(Math.abs(a.x - b.x), Math.abs(a.y - b.y)) < MIN_VISIBLE_PX;
}

function unionBbox(tracks: Track[]): Bbox | null {
    const boxes = tracks
        .map((t) => t.bbox)
        .filter((b): b is Bbox => b !== null);

    if (boxes.length === 0) {
        return null;
    }

    return [
        Math.min(...boxes.map((b) => b[0])),
        Math.min(...boxes.map((b) => b[1])),
        Math.max(...boxes.map((b) => b[2])),
        Math.max(...boxes.map((b) => b[3])),
    ];
}
