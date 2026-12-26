import 'maplibre-gl/dist/maplibre-gl.css';
import * as maplibregl from 'maplibre-gl';
import type { GeoJSONSource } from 'maplibre-gl';
import { useEffect, useRef, useState } from 'react';
import { legColors, poiGroups } from '@/lib/itinerary';
import { attachHoverMarker } from '@/lib/map-hover';
import { createMap, hideBasemapRoutes, mapStyle } from '@/lib/map-style';
import {
    cutRange,
    lineBetween,
    nearestDistance,
    sampleAt,
    stageColor,
    totalDistance,
} from '@/lib/stage-split';
import type { Lodging, StageCut, TrackSample } from '@/lib/stage-split';
import type { Bbox } from '@/types';

type Props = {
    samples: TrackSample[];
    cuts: StageCut[];
    lodgings: Lodging[];
    minStage: number;
    /** Etapa a destacar (índice). */
    highlighted: number | null;
    onMove: (index: number, distance: number) => void;
    className?: string;
};

const lodgingColor = poiGroups.find((g) => g.key === 'dormir')!.color;

/**
 * Trilho a dividir: uma cor por etapa, os sítios para dormir, e um pino
 * numerado em cada fim de etapa, que se arrasta ao longo do trilho.
 */
export function SplitMap({
    samples,
    cuts,
    lodgings,
    minStage,
    highlighted,
    onMove,
    className,
}: Props) {
    const container = useRef<HTMLDivElement>(null);
    const mapRef = useRef<maplibregl.Map | null>(null);
    const markers = useRef<maplibregl.Marker[]>([]);
    const [loaded, setLoaded] = useState(false);
    const latest = useRef({ samples, cuts, minStage, onMove });
    latest.current = { samples, cuts, minStage, onMove };

    useEffect(() => {
        if (!container.current) {
            return;
        }

        const map = createMap({
            container: container.current,
            style: mapStyle,
            bounds: boundsOf(samples),
            fitBoundsOptions: { padding: 40 },
            attributionControl: { compact: true },
        });

        if (!map) {
            return;
        }

        mapRef.current = map;
        hideBasemapRoutes(map);
        map.addControl(new maplibregl.NavigationControl(), 'top-right');
        map.addControl(new maplibregl.ScaleControl({ unit: 'metric' }));

        map.on('load', () => {
            map.addSource('stages', { type: 'geojson', data: collection([]) });
            map.addSource('lodgings', {
                type: 'geojson',
                data: collection(
                    lodgings.map((lodging) => ({
                        type: 'Feature',
                        properties: {
                            name: lodging.name,
                            category: lodging.category,
                        },
                        geometry: {
                            type: 'Point',
                            coordinates: [lodging.lon, lodging.lat],
                        },
                    })),
                ),
            });
            map.addLayer({
                id: 'stages-casing',
                type: 'line',
                source: 'stages',
                layout: { 'line-cap': 'round', 'line-join': 'round' },
                paint: {
                    'line-color': '#ffffff',
                    'line-width': ['case', ['get', 'highlighted'], 11, 8],
                },
            });
            map.addLayer({
                id: 'stages-line',
                type: 'line',
                source: 'stages',
                layout: { 'line-cap': 'butt', 'line-join': 'round' },
                paint: {
                    'line-color': ['get', 'color'],
                    'line-width': ['case', ['get', 'highlighted'], 7, 5],
                },
            });
            map.addLayer({
                id: 'lodgings-dot',
                type: 'circle',
                source: 'lodgings',
                // De longe tapavam o trilho.
                minzoom: 9.5,
                paint: {
                    'circle-radius': [
                        'interpolate',
                        ['linear'],
                        ['zoom'],
                        10,
                        4,
                        13,
                        7,
                    ],
                    'circle-color': lodgingColor,
                    'circle-stroke-color': '#ffffff',
                    'circle-stroke-width': 1.5,
                },
            });

            map.on('click', 'lodgings-dot', (event) => {
                const lodging = event.features?.[0]?.properties as
                    | { name: string; category: string }
                    | undefined;

                if (!lodging) {
                    return;
                }

                new maplibregl.Popup({ closeButton: false })
                    .setLngLat(event.lngLat)
                    .setText(`${lodging.name} · ${lodging.category}`)
                    .addTo(map);
            });
            map.on('mouseenter', 'lodgings-dot', () => {
                map.getCanvas().style.cursor = 'pointer';
            });
            map.on('mouseleave', 'lodgings-dot', () => {
                map.getCanvas().style.cursor = '';
            });

            map.resize();
            setLoaded(true);
        });

        const detachHover = attachHoverMarker(map);
        const observer = new ResizeObserver(() => map.resize());
        observer.observe(container.current);

        return () => {
            observer.disconnect();
            detachHover();
            map.remove();
            mapRef.current = null;
            markers.current = [];
            setLoaded(false);
        };
        // O trilho e os sítios para dormir não mudam enquanto a página está aberta.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    useEffect(() => {
        const source = loaded
            ? (mapRef.current?.getSource('stages') as GeoJSONSource | undefined)
            : undefined;
        const ends = [
            0,
            ...cuts.map((c) => c.distance_m),
            totalDistance(samples),
        ];

        void source?.setData(
            collection(
                ends.slice(1).map((end, i) => ({
                    type: 'Feature',
                    properties: {
                        color:
                            i === highlighted
                                ? legColors.selected
                                : stageColor(i),
                        highlighted: i === highlighted,
                    },
                    geometry: {
                        type: 'LineString',
                        coordinates: lineBetween(samples, ends[i], end),
                    },
                })),
            ),
        );
    }, [samples, cuts, highlighted, loaded]);

    // Um pino por fim de etapa; ao mudar a lista, os que já existem só mudam de sítio.
    useEffect(() => {
        const map = mapRef.current;

        if (!map) {
            return;
        }

        markers.current.splice(cuts.length).forEach((m) => m.remove());

        cuts.forEach((cut, i) => {
            const [lon, lat] = sampleAt(samples, cut.distance_m);
            const existing = markers.current[i];

            if (existing) {
                existing.setLngLat([lon, lat]);

                return;
            }

            const marker = new maplibregl.Marker({
                element: pin(i + 1),
                draggable: true,
            })
                .setLngLat([lon, lat])
                .addTo(map);
            marker.on('drag', () => {
                const now = latest.current;
                const { lng, lat: y } = marker.getLngLat();
                const [from, to] = cutRange(
                    now.cuts,
                    i,
                    totalDistance(now.samples),
                    now.minStage,
                );
                const distance = nearestDistance(
                    now.samples,
                    [lng, y],
                    from,
                    to,
                );
                const [snapLon, snapLat] = sampleAt(now.samples, distance);
                marker.setLngLat([snapLon, snapLat]);
                now.onMove(i, distance);
            });
            markers.current[i] = marker;
        });
    }, [samples, cuts, loaded]);

    return (
        <div className={className}>
            <div ref={container} className="h-full w-full" />
        </div>
    );
}

function pin(day: number): HTMLElement {
    const element = document.createElement('div');
    element.className =
        'flex size-7 cursor-grab items-center justify-center rounded-full border-2 border-white bg-caminho text-xs font-bold text-[#17211b] shadow-md';
    element.textContent = String(day);
    element.title = `Fim do dia ${day}: arrasta ao longo do trilho`;

    return element;
}

function collection(features: GeoJSON.Feature[]): GeoJSON.FeatureCollection {
    return { type: 'FeatureCollection', features };
}

function boundsOf(samples: TrackSample[]): Bbox {
    const box: Bbox = [Infinity, Infinity, -Infinity, -Infinity];

    for (const [lon, lat] of samples) {
        box[0] = Math.min(box[0], lon);
        box[1] = Math.min(box[1], lat);
        box[2] = Math.max(box[2], lon);
        box[3] = Math.max(box[3], lat);
    }

    return box;
}
