import type { StyleProp, ViewStyle } from 'react-native';

import type { Bounds, Coordinate, LngLat } from '@/lib/types';

export type MapLine = {
    id: string;
    coordinates: Coordinate[];
    color: string;
    width?: number;
    dashed?: boolean;
    opacity?: number;
};

export type MapPoint = { id: number; lngLat: LngLat; color: string; selected?: boolean };

/** Para onde a câmara vai. Só se move quando `key` muda: arrastar o mapa não é desfeito. */
export type MapTarget = { key: string } & ({ bounds: Bounds } | { center: LngLat; zoom: number });

export type MapProps = {
    lines?: MapLine[];
    points?: MapPoint[];
    /** Onde estou. */
    position?: LngLat | null;
    target?: MapTarget | null;
    /** Espaço tapado por painéis, para o conteúdo não ficar atrás deles. */
    padding?: { top: number; right: number; bottom: number; left: number };
    onPressPoint?: (id: number) => void;
    interactive?: boolean;
    style?: StyleProp<ViewStyle>;
};

/** Antes de se saber onde a pessoa está: o Noroeste, com os Caminhos portugueses. */
export const START: { center: LngLat; zoom: number } = { center: [-8.4, 41.7], zoom: 7 };

export const NO_PADDING = { top: 32, right: 32, bottom: 32, left: 32 };

export function linesGeoJson(lines: MapLine[]): GeoJSON.FeatureCollection {
    return {
        type: 'FeatureCollection',
        features: lines.map((line) => ({
            type: 'Feature',
            properties: { color: line.color, width: line.width ?? 5, dashed: line.dashed ?? false, opacity: line.opacity ?? 1 },
            geometry: { type: 'LineString', coordinates: line.coordinates.map(([lon, lat]) => [lon, lat]) },
        })),
    };
}

export function pointsGeoJson(points: MapPoint[]): GeoJSON.FeatureCollection {
    return {
        type: 'FeatureCollection',
        features: points.map((p) => ({
            type: 'Feature',
            id: p.id,
            properties: { id: p.id, color: p.color, radius: p.selected ? 11 : 7 },
            geometry: { type: 'Point', coordinates: p.lngLat },
        })),
    };
}

export function positionGeoJson(position: LngLat | null | undefined): GeoJSON.FeatureCollection {
    return {
        type: 'FeatureCollection',
        features: position ? [{ type: 'Feature', properties: {}, geometry: { type: 'Point', coordinates: position } }] : [],
    };
}
