import type {
    ExpressionSpecification,
    GeoJSONSource,
    Map as MapLibreMap,
} from 'maplibre-gl';
import { useEffect, useRef } from 'react';
import type { RefObject } from 'react';
import { ACTIVITY_TYPES } from '@/lib/activity-icons';
import { addPinImages } from '@/lib/track-pins';
import type { Track, TrackStart } from '@/types';

export const PIN_LAYERS = ['chosen-pins', 'start-pins'];

/** Inícios a menos disto (graus, ~1 km) contam como o mesmo sítio. */
const SAME_PLACE = 0.01;

type Options = {
    starts: TrackStart[];
    chosen: Track[];
    /** Carregar num ícone: escolhe o trilho, ou tira-o. */
    onPick: (id: number) => void;
    /** Vários trilhos começam no mesmo sítio: é preciso perguntar qual. */
    onPickGroup: (ids: number[]) => void;
};

/**
 * Ícones no início de cada trilho. Os que ficam perto uns dos outros juntam-se
 * num só, com as atividades e o número; os escolhidos têm o número e a cor da escolha.
 */
export function useStartPins(
    mapRef: RefObject<MapLibreMap | null>,
    loaded: boolean,
    { starts, chosen, onPick, onPickGroup }: Options,
): void {
    const callbacks = useRef({ onPick, onPickGroup });
    callbacks.current = { onPick, onPickGroup };

    useEffect(() => {
        const map = mapRef.current;

        if (!loaded || !map) {
            return;
        }

        addPinImages(map);
        map.addSource('starts', {
            type: 'geojson',
            data: { type: 'FeatureCollection', features: [] },
            cluster: true,
            clusterRadius: 44,
            clusterMaxZoom: 16,
            // Que atividades há no grupo: 1 ou 0 para cada uma.
            clusterProperties: Object.fromEntries(
                ACTIVITY_TYPES.map((type) => [
                    type,
                    ['max', ['case', ['==', ['get', 'activity'], type], 1, 0]],
                ]),
            ),
        });
        map.addSource('chosen', {
            type: 'geojson',
            data: { type: 'FeatureCollection', features: [] },
        });
        map.addLayer({
            id: 'start-pins',
            type: 'symbol',
            source: 'starts',
            layout: {
                'icon-image': [
                    'case',
                    ['has', 'point_count'],
                    [
                        'concat',
                        'group-',
                        ['get', 'point_count'],
                        '-',
                        ...ACTIVITY_TYPES.map(
                            (type): ExpressionSpecification => ['get', type],
                        ),
                    ],
                    ['get', 'icon'],
                ],
                'icon-allow-overlap': true,
            },
        });
        map.addLayer({
            id: 'chosen-pins',
            type: 'symbol',
            source: 'chosen',
            layout: {
                'icon-image': ['get', 'icon'],
                'icon-allow-overlap': true,
                'icon-offset': ['array', 'number', 2, ['get', 'offset']],
            },
        });

        map.on('click', (event) => {
            const hits = map.queryRenderedFeatures(event.point, {
                layers: PIN_LAYERS,
            });
            const chosenHit = hits.find((h) => h.layer.id === 'chosen-pins');
            const group = hits.find((h) => h.properties.cluster);

            if (chosenHit) {
                callbacks.current.onPick(Number(chosenHit.properties.id));
            } else if (group) {
                void openGroup(
                    map,
                    Number(group.properties.cluster_id),
                    Number(group.properties.point_count),
                    callbacks.current.onPickGroup,
                );
            } else {
                const ids = [
                    ...new Set(hits.map((h) => Number(h.properties.id))),
                ];

                if (ids.length === 1) {
                    callbacks.current.onPick(ids[0]);
                } else if (ids.length > 1) {
                    callbacks.current.onPickGroup(ids);
                }
            }
        });
        map.on('mousemove', PIN_LAYERS, () => {
            map.getCanvas().style.cursor = 'pointer';
        });
        map.on('mouseleave', PIN_LAYERS, () => {
            map.getCanvas().style.cursor = '';
        });
    }, [mapRef, loaded]);

    useEffect(() => {
        const map = mapRef.current;

        if (!loaded || !map) {
            return;
        }

        const chosenIds = new Set(chosen.map((t) => t.id));
        void map.getSource<GeoJSONSource>('starts')?.setData({
            type: 'FeatureCollection',
            features: starts
                .filter((s) => !chosenIds.has(s.id))
                .map((s) =>
                    pin(
                        s.id,
                        `start-${s.activity_type}`,
                        [s.lon, s.lat],
                        s.activity_type,
                    ),
                ),
        });
        void map.getSource<GeoJSONSource>('chosen')?.setData({
            type: 'FeatureCollection',
            features: chosen.flatMap((t, i) => {
                const start = t.geometry?.coordinates[0];

                if (!start) {
                    return [];
                }

                // Os que começam no mesmo sítio ficam lado a lado.
                const before = chosen
                    .slice(0, i)
                    .filter((o) =>
                        isSamePlace(o.geometry?.coordinates[0], start),
                    ).length;
                const feature = pin(t.id, `chosen-${i}`, start);

                return [
                    {
                        ...feature,
                        properties: {
                            ...feature.properties,
                            offset: [before * 24, 0],
                        },
                    },
                ];
            }),
        });
    }, [mapRef, loaded, starts, chosen]);
}

function isSamePlace(a: number[] | undefined, b: number[]): boolean {
    return (
        a !== undefined &&
        Math.abs(a[0] - b[0]) < 0.0005 &&
        Math.abs(a[1] - b[1]) < 0.0005
    );
}

function pin(
    id: number,
    icon: string,
    coordinates: number[],
    activity?: string,
): GeoJSON.Feature<GeoJSON.Point> {
    return {
        type: 'Feature',
        properties: { id, icon, activity },
        geometry: { type: 'Point', coordinates: coordinates.slice(0, 2) },
    };
}

/** Aproxima o mapa até os ícones se separarem; se é tudo no mesmo sítio, pergunta qual. */
async function openGroup(
    map: MapLibreMap,
    clusterId: number,
    count: number,
    onPickGroup: (ids: number[]) => void,
): Promise<void> {
    const source = map.getSource<GeoJSONSource>('starts');

    if (!source) {
        return;
    }

    try {
        const leaves = await source.getClusterLeaves(clusterId, count, 0);
        const points = leaves.map(
            (l) => (l.geometry as GeoJSON.Point).coordinates,
        );
        const [lons, lats] = [points.map((p) => p[0]), points.map((p) => p[1])];
        const [west, east] = [Math.min(...lons), Math.max(...lons)];
        const [south, north] = [Math.min(...lats), Math.max(...lats)];

        if (east - west < SAME_PLACE && north - south < SAME_PLACE) {
            onPickGroup(leaves.map((l) => Number(l.properties?.id)));

            return;
        }

        map.fitBounds([west, south, east, north], {
            padding: 60,
            maxZoom: 15,
            duration: 500,
        });
    } catch {
        // Os ícones mudaram entretanto (filtro novo): não há grupo para abrir.
    }
}
