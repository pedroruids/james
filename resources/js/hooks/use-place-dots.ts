import * as maplibregl from 'maplibre-gl';
import type { GeoJSONSource } from 'maplibre-gl';
import { useEffect, useRef } from 'react';
import type { RefObject } from 'react';
import { legColors } from '@/lib/itinerary';

export const PLACE_LAYER = 'place-dots';

/** Folga (px) à volta de um ponto: com o dedo não se acerta em cheio. */
const TOUCH_PX = 8;

export type Point = { lat: number; lon: number };

export type PlaceDot = Point & {
    key: string;
    color: string;
    /** Já está na lista (grande) ou é uma sugestão (pequeno). */
    chosen: boolean;
};

export type PlaceLayer = {
    dots: PlaceDot[];
    /** Sítio a mostrar: um objeto novo volta a centrar o mapa. */
    focus: (Point & { name: string }) | null;
    /** Local marcado para um sítio que se está a juntar. */
    point: Point | null;
    onPick?: (key: string) => void;
    /** Só enquanto se marca um local: qualquer clique no mapa conta. */
    onPoint?: (point: Point) => void;
};

/** Os sítios de uma lista no mapa, com o nome do que está em foco. */
export function usePlaceDots(
    mapRef: RefObject<maplibregl.Map | null>,
    loaded: boolean,
    layer: PlaceLayer | undefined,
): void {
    const callbacks = useRef(layer);
    callbacks.current = layer;

    const active = layer !== undefined;
    useEffect(() => {
        const map = mapRef.current;

        if (!loaded || !map || !active) {
            return;
        }

        map.addSource('places', { type: 'geojson', data: collection([]) });
        map.addLayer({
            id: PLACE_LAYER,
            type: 'circle',
            source: 'places',
            paint: {
                'circle-radius': ['case', ['get', 'chosen'], 9, 5.5],
                'circle-color': ['get', 'color'],
                'circle-stroke-color': [
                    'case',
                    ['get', 'chosen'],
                    legColors.selected,
                    '#ffffff',
                ],
                'circle-stroke-width': ['case', ['get', 'chosen'], 3.5, 1.5],
            },
        });

        map.on('click', (event) => {
            const { lat, lng: lon } = event.lngLat;

            if (callbacks.current?.onPoint) {
                callbacks.current.onPoint({ lat, lon });

                return;
            }

            const { x, y } = event.point;
            const hits = map.queryRenderedFeatures(
                [
                    [x - TOUCH_PX, y - TOUCH_PX],
                    [x + TOUCH_PX, y + TOUCH_PX],
                ],
                { layers: [PLACE_LAYER] },
            );
            const hit = hits.find((h) => h.properties.chosen) ?? hits[0];

            if (hit) {
                callbacks.current?.onPick?.(String(hit.properties.key));
            }
        });
        map.on('mouseenter', PLACE_LAYER, () => {
            if (!callbacks.current?.onPoint) {
                map.getCanvas().style.cursor = 'pointer';
            }
        });
        map.on('mouseleave', PLACE_LAYER, () => {
            map.getCanvas().style.cursor = callbacks.current?.onPoint
                ? 'crosshair'
                : '';
        });
    }, [mapRef, loaded, active]);

    const dots = layer?.dots;
    useEffect(() => {
        if (loaded && dots) {
            void mapRef.current?.getSource<GeoJSONSource>('places')?.setData(
                collection(
                    // Os escolhidos por cima das sugestões.
                    [...dots].sort(
                        (a, b) => Number(a.chosen) - Number(b.chosen),
                    ),
                ),
            );
        }
    }, [mapRef, loaded, dots]);

    const focus = layer?.focus ?? null;
    useEffect(() => {
        const map = mapRef.current;

        if (!loaded || !map || !focus) {
            return;
        }

        const label = new maplibregl.Popup({
            closeButton: false,
            closeOnClick: false,
            // Por baixo: por cima fica o pino do local que se está a marcar.
            anchor: 'top',
            offset: 12,
            // Os cliques passam para o mapa, para se poder corrigir o local.
            className:
                'text-sm font-semibold [&_.maplibregl-popup-content]:pointer-events-none!',
        })
            .setLngLat([focus.lon, focus.lat])
            .setText(focus.name)
            .addTo(map);
        map.easeTo({
            center: [focus.lon, focus.lat],
            zoom: Math.max(map.getZoom(), 14),
        });
        // No telemóvel, a lista fica abaixo do mapa.
        map.getContainer().scrollIntoView({
            block: 'nearest',
            behavior: 'smooth',
        });

        return () => {
            label.remove();
        };
    }, [mapRef, loaded, focus]);

    const point = layer?.point ?? null;
    useEffect(() => {
        const map = mapRef.current;

        if (!loaded || !map || !point) {
            return;
        }

        const marker = new maplibregl.Marker({ color: '#b4501c' })
            .setLngLat([point.lon, point.lat])
            .addTo(map);

        return () => {
            marker.remove();
        };
    }, [mapRef, loaded, point]);

    const picking = layer?.onPoint !== undefined;
    useEffect(() => {
        const map = mapRef.current;

        if (!loaded || !map || !picking) {
            return;
        }

        map.getCanvas().style.cursor = 'crosshair';

        return () => {
            // O mapa pode já ter sido desmontado.
            if (mapRef.current === map) {
                map.getCanvas().style.cursor = '';
            }
        };
    }, [mapRef, loaded, picking]);
}

function collection(dots: PlaceDot[]): GeoJSON.FeatureCollection {
    return {
        type: 'FeatureCollection',
        features: dots.map(({ key, color, chosen, lat, lon }) => ({
            type: 'Feature',
            properties: { key, color, chosen },
            geometry: { type: 'Point', coordinates: [lon, lat] },
        })),
    };
}
