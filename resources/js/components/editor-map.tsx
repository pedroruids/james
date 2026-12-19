import 'maplibre-gl/dist/maplibre-gl.css';
import * as maplibregl from 'maplibre-gl';
import type { GeoJSONSource } from 'maplibre-gl';
import { useEffect, useRef, useState } from 'react';
import { legColors } from '@/lib/itinerary';
import { attachHoverMarker } from '@/lib/map-hover';
import { createMap, mapStyle } from '@/lib/map-style';
import type { CandidateTrack, EditorSegment } from '@/lib/track-editor';
import { joinedSegments, segmentCoordinates } from '@/lib/track-editor';
import type { Bbox } from '@/types';

const PORTUGAL: Bbox = [-9.6, 36.9, -6.1, 42.2];

/** Cor dos trilhos que se podem reutilizar. */
export const candidateColor = '#2f5da8';

type Props = {
    initialBbox: Bbox | null;
    candidates: CandidateTrack[];
    segments: EditorSegment[];
    mode: 'draw' | 'reuse';
    /** Início escolhido de um troço a reutilizar, à espera do fim. */
    pending: { trackId: number; point: [number, number] } | null;
    onViewChange: (bbox: Bbox) => void;
    /** trackIds: os trilhos debaixo do clique (vários onde se sobrepõem). */
    onClick: (point: [number, number], trackIds: number[]) => void;
    className?: string;
};

/**
 * Mapa do editor: trilhos existentes a azul (para reutilizar), troços
 * reutilizados a verde e desenhados a laranja tracejado.
 */
export function EditorMap({
    initialBbox,
    candidates,
    segments,
    mode,
    pending,
    onViewChange,
    onClick,
    className,
}: Props) {
    const container = useRef<HTMLDivElement>(null);
    const mapRef = useRef<maplibregl.Map | null>(null);
    const [loaded, setLoaded] = useState(false);
    const callbacks = useRef({ onViewChange, onClick, mode });
    callbacks.current = { onViewChange, onClick, mode };

    useEffect(() => {
        if (!container.current) {
            return;
        }

        const map = createMap({
            container: container.current,
            style: mapStyle,
            bounds: initialBbox ?? PORTUGAL,
            fitBoundsOptions: { padding: 40, maxZoom: 14 },
            attributionControl: { compact: true },
            doubleClickZoom: false,
        });

        if (!map) {
            return;
        }

        mapRef.current = map;
        map.addControl(new maplibregl.NavigationControl(), 'top-right');
        map.addControl(new maplibregl.ScaleControl({ unit: 'metric' }));

        const emitView = () => {
            const b = map.getBounds();
            callbacks.current.onViewChange([
                b.getWest(),
                b.getSouth(),
                b.getEast(),
                b.getNorth(),
            ]);
        };

        map.on('load', () => {
            for (const id of ['candidates', 'route', 'vertices', 'pending']) {
                map.addSource(id, { type: 'geojson', data: empty() });
            }

            map.addLayer({
                id: 'candidates-line',
                type: 'line',
                source: 'candidates',
                layout: { 'line-cap': 'round', 'line-join': 'round' },
                paint: {
                    'line-color': [
                        'case',
                        ['get', 'pending'],
                        legColors.selected,
                        candidateColor,
                    ],
                    'line-width': ['case', ['get', 'pending'], 6, 3],
                    'line-opacity': 0.75,
                },
            });
            // Faixa larga e invisível para ser fácil acertar num trilho.
            map.addLayer({
                id: 'candidates-hit',
                type: 'line',
                source: 'candidates',
                paint: {
                    'line-color': '#000000',
                    'line-width': 18,
                    'line-opacity': 0,
                },
            });
            map.addLayer({
                id: 'route-casing',
                type: 'line',
                source: 'route',
                layout: { 'line-cap': 'round', 'line-join': 'round' },
                paint: { 'line-color': '#ffffff', 'line-width': 9 },
            });
            map.addLayer({
                id: 'route-line',
                type: 'line',
                source: 'route',
                layout: { 'line-cap': 'round', 'line-join': 'round' },
                paint: {
                    'line-color': [
                        'case',
                        ['==', ['get', 'kind'], 'drawn'],
                        legColors.optional,
                        legColors.stage,
                    ],
                    'line-width': 5,
                    'line-dasharray': [
                        'case',
                        ['==', ['get', 'kind'], 'drawn'],
                        ['literal', [2, 1.2]],
                        ['literal', [1, 0]],
                    ],
                },
            });
            map.addLayer({
                id: 'vertices-dot',
                type: 'circle',
                source: 'vertices',
                paint: {
                    'circle-radius': [
                        'case',
                        ['to-boolean', ['get', 'end']],
                        7,
                        4,
                    ],
                    'circle-color': [
                        'match',
                        ['get', 'end'],
                        'start',
                        legColors.stage,
                        'finish',
                        '#17211b',
                        '#ffffff',
                    ],
                    'circle-stroke-color': [
                        'case',
                        ['to-boolean', ['get', 'end']],
                        '#ffffff',
                        legColors.optional,
                    ],
                    'circle-stroke-width': 2,
                },
            });
            map.addLayer({
                id: 'pending-dot',
                type: 'circle',
                source: 'pending',
                paint: {
                    'circle-radius': 8,
                    'circle-color': '#17211b',
                    'circle-stroke-color': legColors.selected,
                    'circle-stroke-width': 3,
                },
            });

            map.on('click', (event) => {
                const box: [maplibregl.PointLike, maplibregl.PointLike] = [
                    [event.point.x - 6, event.point.y - 6],
                    [event.point.x + 6, event.point.y + 6],
                ];
                const hits =
                    callbacks.current.mode === 'reuse'
                        ? map.queryRenderedFeatures(box, {
                              layers: ['candidates-hit'],
                          })
                        : [];
                const trackIds = [
                    ...new Set(hits.map((hit) => Number(hit.properties?.id))),
                ].filter((id) => Number.isFinite(id));

                callbacks.current.onClick(
                    [event.lngLat.lng, event.lngLat.lat],
                    trackIds,
                );
            });
            map.on('mousemove', 'candidates-hit', () => {
                if (callbacks.current.mode === 'reuse') {
                    map.getCanvas().style.cursor = 'pointer';
                }
            });
            map.on('mouseleave', 'candidates-hit', () => {
                map.getCanvas().style.cursor =
                    callbacks.current.mode === 'draw' ? 'crosshair' : '';
            });
            map.on('moveend', emitView);

            map.resize();
            map.fitBounds(initialBbox ?? PORTUGAL, {
                padding: 40,
                maxZoom: 14,
                duration: 0,
            });
            setLoaded(true);
            emitView();
        });

        const detachHover = attachHoverMarker(map);
        const observer = new ResizeObserver(() => map.resize());
        observer.observe(container.current);

        return () => {
            observer.disconnect();
            detachHover();
            map.remove();
            mapRef.current = null;
            setLoaded(false);
        };
        // O mapa é criado uma vez; os dados são atualizados nos efeitos abaixo.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    useEffect(() => {
        if (loaded && mapRef.current) {
            mapRef.current.getCanvas().style.cursor =
                mode === 'draw' ? 'crosshair' : '';
        }
    }, [mode, loaded]);

    const source = (id: string) =>
        loaded
            ? (mapRef.current?.getSource(id) as GeoJSONSource | undefined)
            : undefined;

    useEffect(() => {
        void source('candidates')?.setData({
            type: 'FeatureCollection',
            features: candidates
                .filter((t) => t.geometry)
                .map((t) => ({
                    type: 'Feature',
                    properties: {
                        id: t.id,
                        pending: pending?.trackId === t.id,
                    },
                    geometry: t.geometry!,
                })),
        });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [candidates, pending, loaded]);

    useEffect(() => {
        const lines = joinedSegments(segments);
        void source('route')?.setData({
            type: 'FeatureCollection',
            features: segments
                .map((s, i) => ({
                    type: 'Feature' as const,
                    properties: { kind: s.kind },
                    geometry: {
                        type: 'LineString' as const,
                        coordinates: lines[i],
                    },
                }))
                .filter((f) => f.geometry.coordinates.length >= 2),
        });

        // Pontos clicados; os troços encaixados só mostram o ponto final.
        const vertices = segments.flatMap((s) =>
            s.kind !== 'drawn' ? [] : s.snapped ? s.points.slice(-1) : s.points,
        );
        const all = segments.flatMap(segmentCoordinates);
        const ends = all.length
            ? [
                  { end: 'start', c: all[0] },
                  ...(all.length > 1
                      ? [{ end: 'finish', c: all[all.length - 1] }]
                      : []),
              ]
            : [];

        void source('vertices')?.setData({
            type: 'FeatureCollection',
            features: [
                ...vertices.map((c) => ({ end: false as string | false, c })),
                ...ends,
            ].map(({ end, c }) => ({
                type: 'Feature',
                properties: { end },
                geometry: { type: 'Point', coordinates: [c[0], c[1]] },
            })),
        });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [segments, loaded]);

    useEffect(() => {
        void source('pending')?.setData(
            pending
                ? {
                      type: 'FeatureCollection',
                      features: [
                          {
                              type: 'Feature',
                              properties: {},
                              geometry: {
                                  type: 'Point',
                                  coordinates: pending.point,
                              },
                          },
                      ],
                  }
                : empty(),
        );
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [pending, loaded]);

    return (
        <div className={className}>
            <div ref={container} className="size-full" />
        </div>
    );
}

function empty(): GeoJSON.FeatureCollection {
    return { type: 'FeatureCollection', features: [] };
}
