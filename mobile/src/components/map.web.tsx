import 'maplibre-gl/dist/maplibre-gl.css';

import maplibregl from 'maplibre-gl';
import { useEffect, useRef } from 'react';
import { View } from 'react-native';

import { MAP_STYLE } from '@/lib/config';
import { colors } from '@/lib/theme';

import { linesGeoJson, NO_PADDING, pointsGeoJson, positionGeoJson, START, type MapProps } from './map-types';

/** Mapa no browser, para ver a app sem telemóvel durante o desenvolvimento. */
export function Map({
    lines = [], points = [], position, target, padding = NO_PADDING, onPressPoint, interactive = true, style,
}: MapProps) {
    const container = useRef<HTMLDivElement>(null);
    const map = useRef<maplibregl.Map | null>(null);
    const latest = useRef({ lines, points, position, target, padding, onPressPoint });

    const draw = () => {
        const set = (id: string, data: GeoJSON.FeatureCollection) =>
            (map.current?.getSource(id) as maplibregl.GeoJSONSource | undefined)?.setData(data);
        set('lines', linesGeoJson(latest.current.lines));
        set('points', pointsGeoJson(latest.current.points));
        set('position', positionGeoJson(latest.current.position));
    };

    const move = (animate: boolean) => {
        const { target: to, padding: space } = latest.current;
        if (to && 'bounds' in to) {
            map.current?.fitBounds(to.bounds, { padding: space, animate });
        } else if (to) {
            map.current?.easeTo({ center: to.center, zoom: to.zoom, padding: space, animate });
        }
    };

    useEffect(() => {
        latest.current = { lines, points, position, target, padding, onPressPoint };
        draw();
    });

    useEffect(() => {
        const instance = new maplibregl.Map({
            container: container.current!, style: MAP_STYLE, ...START, interactive, attributionControl: false,
        });
        map.current = instance;
        instance.on('load', () => {
            const empty = { type: 'geojson' as const, data: linesGeoJson([]) };
            instance.addSource('lines', empty);
            instance.addSource('points', empty);
            instance.addSource('position', empty);
            instance.addLayer({ id: 'casing', type: 'line', source: 'lines', filter: ['==', ['get', 'dashed'], false], layout: { 'line-cap': 'round', 'line-join': 'round' }, paint: { 'line-color': '#FFFFFF', 'line-width': ['+', ['get', 'width'], 3], 'line-opacity': ['*', ['get', 'opacity'], 0.8] } });
            instance.addLayer({ id: 'solid', type: 'line', source: 'lines', filter: ['==', ['get', 'dashed'], false], layout: { 'line-cap': 'round', 'line-join': 'round' }, paint: { 'line-color': ['get', 'color'], 'line-width': ['get', 'width'], 'line-opacity': ['get', 'opacity'] } });
            instance.addLayer({ id: 'dashed', type: 'line', source: 'lines', filter: ['==', ['get', 'dashed'], true], paint: { 'line-color': ['get', 'color'], 'line-width': ['get', 'width'], 'line-opacity': ['get', 'opacity'], 'line-dasharray': [2, 1.4] } });
            instance.addLayer({ id: 'points', type: 'circle', source: 'points', paint: { 'circle-color': ['get', 'color'], 'circle-radius': ['get', 'radius'], 'circle-stroke-color': '#FFFFFF', 'circle-stroke-width': 2 } });
            instance.addLayer({ id: 'halo', type: 'circle', source: 'position', paint: { 'circle-color': colors.position, 'circle-radius': 24, 'circle-opacity': 0.15 } });
            instance.addLayer({ id: 'dot', type: 'circle', source: 'position', paint: { 'circle-color': colors.position, 'circle-radius': 8, 'circle-stroke-color': '#FFFFFF', 'circle-stroke-width': 3 } });
            instance.on('click', 'points', (event) => {
                const id = event.features?.[0]?.properties?.id as number | undefined;
                if (id !== undefined) {
                    latest.current.onPressPoint?.(Number(id));
                }
            });
            draw();
            move(false);
        });

        return () => {
            map.current = null;
            instance.remove();
        };
    }, [interactive]);

    const key = target?.key;
    useEffect(() => {
        if (map.current?.loaded()) {
            move(true);
        }
    }, [key]);

    return <View style={[{ flex: 1 }, style]}><div ref={container} style={{ position: 'absolute', inset: 0 }} /></View>;
}
