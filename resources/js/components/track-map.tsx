import 'maplibre-gl/dist/maplibre-gl.css';
import * as maplibregl from 'maplibre-gl';
import type { GeoJSONSource } from 'maplibre-gl';
import { useEffect, useRef, useState } from 'react';
import { attachHoverMarker } from '@/lib/map-hover';
import { createMap, hideBasemapRoutes, mapStyle } from '@/lib/map-style';
import type { Bbox, Track } from '@/types';

const PORTUGAL: Bbox = [-9.6, 36.9, -6.1, 42.2];
const DEFAULT_COLOR = '#e4572e';

type Props = {
    tracks: Track[];
    /** Cor de cada trilho, pela ordem de `tracks`. */
    colorOf?: (index: number) => string;
    onSelect?: (track: Track) => void;
    className?: string;
};

export function TrackMap({ tracks, colorOf, onSelect, className }: Props) {
    const container = useRef<HTMLDivElement>(null);
    const mapRef = useRef<maplibregl.Map | null>(null);
    const [loaded, setLoaded] = useState(false);
    const fittedIds = useRef<number[]>([]);
    const latest = useRef({ tracks, onSelect });
    latest.current = { tracks, onSelect };

    // Cria o mapa uma vez; os trilhos são atualizados no efeito abaixo.
    useEffect(() => {
        if (!container.current) {
            return;
        }

        const map = createMap({
            container: container.current,
            style: mapStyle,
            bounds: unionBbox(latest.current.tracks) ?? PORTUGAL,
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
        const added = tracks.some((t) => !before.includes(t.id));
        const bounds = unionBbox(tracks);
        fittedIds.current = tracks.map((t) => t.id);

        if (added && bounds) {
            map.fitBounds(bounds, {
                padding: 40,
                maxZoom: 15,
                duration: before.length > 0 ? 500 : 0,
            });
        }
    }, [tracks, colorOf, loaded]);

    return <div ref={container} className={className} />;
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
