import { Camera, GeoJSONSource, Layer, Map as MapLibreMap, type CameraRef } from '@maplibre/maplibre-react-native';
import { useEffect, useRef, useState } from 'react';

import { MAP_STYLE } from '@/lib/config';
import { colors } from '@/lib/theme';

import { linesGeoJson, NO_PADDING, pointsGeoJson, positionGeoJson, START, type MapProps } from './map-types';

/** Mapa nativo (MapLibre). A versão web, só para desenvolvimento, está em map.web.tsx. */
export function Map({
    lines = [], points = [], position, target, padding = NO_PADDING, onPressPoint, interactive = true, style,
}: MapProps) {
    const camera = useRef<CameraRef>(null);
    const latest = useRef({ target, padding });
    // O mapa já abre no primeiro destino; só os seguintes movem a câmara.
    const [start] = useState(target);

    useEffect(() => {
        latest.current = { target, padding };
    });

    const key = target?.key;
    useEffect(() => {
        const { target: to, padding: space } = latest.current;
        if (!to || to.key === start?.key) {
            return;
        }
        if ('bounds' in to) {
            camera.current?.fitBounds(to.bounds, { padding: space, duration: 600 });
        } else {
            camera.current?.easeTo({ center: to.center, zoom: to.zoom, padding: space, duration: 600 });
        }
    }, [key, start]);

    return (
        <MapLibreMap
            style={[{ flex: 1 }, style]}
            mapStyle={MAP_STYLE}
            dragPan={interactive}
            touchZoom={interactive}
            doubleTapZoom={interactive}
            touchRotate={false}
            touchPitch={false}
            compass={false}
            logo={false}
            attributionPosition={{ bottom: padding.bottom + 4 - NO_PADDING.bottom, right: 8 }}
        >
            <Camera ref={camera} initialViewState={start
                ? ('bounds' in start ? { bounds: start.bounds, padding } : { center: start.center, zoom: start.zoom, padding })
                : START} />
            <GeoJSONSource id="james-lines" data={linesGeoJson(lines)}>
                <Layer id="james-lines-casing" type="line" filter={['==', ['get', 'dashed'], false]}
                    layout={{ 'line-cap': 'round', 'line-join': 'round' }}
                    paint={{ 'line-color': '#FFFFFF', 'line-width': ['+', ['get', 'width'], 3], 'line-opacity': ['*', ['get', 'opacity'], 0.8] }} />
                <Layer id="james-lines-solid" type="line" filter={['==', ['get', 'dashed'], false]}
                    layout={{ 'line-cap': 'round', 'line-join': 'round' }}
                    paint={{ 'line-color': ['get', 'color'], 'line-width': ['get', 'width'], 'line-opacity': ['get', 'opacity'] }} />
                <Layer id="james-lines-dashed" type="line" filter={['==', ['get', 'dashed'], true]}
                    layout={{ 'line-join': 'round' }}
                    paint={{ 'line-color': ['get', 'color'], 'line-width': ['get', 'width'], 'line-opacity': ['get', 'opacity'], 'line-dasharray': [2, 1.4] }} />
            </GeoJSONSource>
            <GeoJSONSource id="james-points" data={pointsGeoJson(points)} hitbox={{ top: 12, right: 12, bottom: 12, left: 12 }}
                onPress={onPressPoint && ((event) => {
                    const id: unknown = event.nativeEvent.features[0]?.properties?.id;
                    if (id !== undefined) {
                        onPressPoint(Number(id));
                    }
                })}>
                <Layer id="james-points-circle" type="circle"
                    paint={{ 'circle-color': ['get', 'color'], 'circle-radius': ['get', 'radius'], 'circle-stroke-color': '#FFFFFF', 'circle-stroke-width': 2 }} />
            </GeoJSONSource>
            <GeoJSONSource id="james-position" data={positionGeoJson(position)}>
                <Layer id="james-position-halo" type="circle" paint={{ 'circle-color': colors.position, 'circle-radius': 24, 'circle-opacity': 0.15 }} />
                <Layer id="james-position-dot" type="circle"
                    paint={{ 'circle-color': colors.position, 'circle-radius': 8, 'circle-stroke-color': '#FFFFFF', 'circle-stroke-width': 3 }} />
            </GeoJSONSource>
        </MapLibreMap>
    );
}
