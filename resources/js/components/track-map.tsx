import 'maplibre-gl/dist/maplibre-gl.css';
import * as maplibregl from 'maplibre-gl';
import { useEffect, useRef } from 'react';
import { attachHoverMarker } from '@/lib/map-hover';
import { createMap, hideBasemapRoutes, mapStyle } from '@/lib/map-style';
import type { Bbox, Track } from '@/types';

const PORTUGAL: Bbox = [-9.6, 36.9, -6.1, 42.2];

type Props = {
    tracks: Track[];
    onSelect?: (track: Track) => void;
    className?: string;
};

export function TrackMap({ tracks, onSelect, className }: Props) {
    const container = useRef<HTMLDivElement>(null);
    const onSelectRef = useRef(onSelect);
    onSelectRef.current = onSelect;

    useEffect(() => {
        if (!container.current) {
            return;
        }

        const map = createMap({
            container: container.current,
            style: mapStyle,
            bounds: unionBbox(tracks) ?? PORTUGAL,
            fitBoundsOptions: { padding: 40, maxZoom: 15 },
        });

        if (!map) {
            return;
        }

        hideBasemapRoutes(map);
        map.addControl(new maplibregl.NavigationControl(), 'top-right');
        map.addControl(new maplibregl.ScaleControl({ unit: 'metric' }));
        const detachHover = attachHoverMarker(map);

        map.on('load', () => {
            map.addSource('tracks', {
                type: 'geojson',
                data: {
                    type: 'FeatureCollection',
                    features: tracks
                        .filter((t) => t.geometry)
                        .map((t) => ({
                            type: 'Feature',
                            id: t.id,
                            properties: { id: t.id, name: t.name },
                            geometry: t.geometry!,
                        })),
                },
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
                paint: { 'line-color': '#e4572e', 'line-width': 4 },
            });

            map.on('click', 'tracks-line', (event) => {
                const id = event.features?.[0]?.properties?.id as
                    | number
                    | undefined;
                const track = tracks.find((t) => t.id === id);

                if (track) {
                    onSelectRef.current?.(track);
                }
            });

            map.on('mouseenter', 'tracks-line', () => {
                map.getCanvas().style.cursor = onSelectRef.current
                    ? 'pointer'
                    : '';
            });
            map.on('mouseleave', 'tracks-line', () => {
                map.getCanvas().style.cursor = '';
            });

            // O contentor pode ter mudado de tamanho desde que o mapa nasceu:
            // volta a enquadrar os trilhos.
            map.resize();
            map.fitBounds(unionBbox(tracks) ?? PORTUGAL, {
                padding: 40,
                maxZoom: 15,
                duration: 0,
            });
        });

        return () => {
            detachHover();
            map.remove();
        };
    }, [tracks]);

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
