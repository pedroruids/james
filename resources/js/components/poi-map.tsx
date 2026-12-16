import 'maplibre-gl/dist/maplibre-gl.css';
import * as maplibregl from 'maplibre-gl';
import type { GeoJSONSource } from 'maplibre-gl';
import { useEffect, useRef, useState } from 'react';
import { legColors, poiGroups } from '@/lib/itinerary';
import { createMap, mapStyle } from '@/lib/map-style';
import type { Bbox, PoiFeature, PoiGroup } from '@/types';

const PORTUGAL: Bbox = [-9.6, 36.9, -6.1, 42.2];

type Props = {
    pois: PoiFeature[];
    /** Grupos visíveis (por omissão, todos). */
    groups?: PoiGroup[];
    selectedId?: number | null;
    /** Ponto marcado (ex.: local de uma proposta). */
    marker?: { lat: number; lon: number } | null;
    center?: { lat: number; lon: number; zoom?: number } | null;
    onViewChange?: (bbox: Bbox) => void;
    onSelectPoi?: (id: number) => void;
    onMapClick?: (point: { lat: number; lon: number }) => void;
    interactive?: boolean;
    className?: string;
};

const groupColor: maplibregl.ExpressionSpecification = [
    'match',
    ['get', 'group'],
    ...poiGroups.flatMap((g) => [g.key, g.color]),
    '#4e5a53',
] as unknown as maplibregl.ExpressionSpecification;

/**
 * Mapa de POIs: um ponto por POI com a cor do grupo (dormir, comer, ver,
 * serviços). As propostas ainda pendentes aparecem esbatidas e com contorno
 * amarelo.
 */
export function PoiMap({
    pois,
    groups,
    selectedId = null,
    marker = null,
    center = null,
    onViewChange,
    onSelectPoi,
    onMapClick,
    interactive = true,
    className,
}: Props) {
    const container = useRef<HTMLDivElement>(null);
    const mapRef = useRef<maplibregl.Map | null>(null);
    const [loaded, setLoaded] = useState(false);
    const callbacks = useRef({ onViewChange, onSelectPoi, onMapClick });
    callbacks.current = { onViewChange, onSelectPoi, onMapClick };

    useEffect(() => {
        if (!container.current) {
            return;
        }

        const start = center ?? marker;
        const map = createMap({
            container: container.current,
            style: mapStyle,
            ...(start
                ? {
                      center: [start.lon, start.lat] as [number, number],
                      zoom: center?.zoom ?? 14,
                  }
                : {
                      bounds: PORTUGAL,
                      fitBoundsOptions: { padding: 20 },
                  }),
            interactive,
            attributionControl: { compact: true },
        });

        if (!map) {
            return;
        }

        mapRef.current = map;

        if (interactive) {
            map.addControl(new maplibregl.NavigationControl(), 'top-right');
            map.addControl(
                new maplibregl.GeolocateControl({
                    positionOptions: { enableHighAccuracy: true },
                }),
                'top-right',
            );
            map.addControl(new maplibregl.ScaleControl({ unit: 'metric' }));
        }

        const emitView = () => {
            const b = map.getBounds();
            callbacks.current.onViewChange?.([
                b.getWest(),
                b.getSouth(),
                b.getEast(),
                b.getNorth(),
            ]);
        };

        map.on('load', () => {
            map.addSource('pois', { type: 'geojson', data: empty() });
            map.addSource('marker', { type: 'geojson', data: empty() });

            map.addLayer({
                id: 'pois-dot',
                type: 'circle',
                source: 'pois',
                paint: {
                    'circle-radius': [
                        'case',
                        ['boolean', ['get', 'selected'], false],
                        10,
                        7,
                    ],
                    'circle-color': groupColor,
                    'circle-opacity': [
                        'case',
                        ['==', ['get', 'status'], 'pending'],
                        0.55,
                        1,
                    ],
                    'circle-stroke-color': [
                        'case',
                        ['boolean', ['get', 'selected'], false],
                        legColors.selected,
                        ['==', ['get', 'status'], 'pending'],
                        legColors.selected,
                        '#ffffff',
                    ],
                    'circle-stroke-width': 2.5,
                },
            });
            // Nomes só com um estilo que tenha fontes (o MapTiler tem; o raster do OSM não).
            if (map.getStyle().glyphs) {
                map.addLayer({
                    id: 'pois-label',
                    type: 'symbol',
                    source: 'pois',
                    minzoom: 14,
                    layout: {
                        'text-field': ['get', 'name'],
                        'text-size': 12,
                        'text-offset': [0, 1.2],
                        'text-anchor': 'top',
                        'text-optional': true,
                    },
                    paint: {
                        'text-color': '#17211b',
                        'text-halo-color': '#ffffff',
                        'text-halo-width': 1.5,
                    },
                });
            }
            map.addLayer({
                id: 'marker-dot',
                type: 'circle',
                source: 'marker',
                paint: {
                    'circle-radius': 9,
                    'circle-color': '#17211b',
                    'circle-stroke-color': legColors.selected,
                    'circle-stroke-width': 3,
                },
            });

            map.on('click', (event) => {
                const hit = map.queryRenderedFeatures(
                    [
                        [event.point.x - 5, event.point.y - 5],
                        [event.point.x + 5, event.point.y + 5],
                    ],
                    { layers: ['pois-dot'] },
                )[0];
                const id = hit?.properties?.id as number | undefined;

                if (
                    id &&
                    callbacks.current.onSelectPoi &&
                    !callbacks.current.onMapClick
                ) {
                    callbacks.current.onSelectPoi(id);

                    return;
                }

                callbacks.current.onMapClick?.({
                    lat: event.lngLat.lat,
                    lon: event.lngLat.lng,
                });
            });
            map.on('mouseenter', 'pois-dot', () => {
                if (callbacks.current.onSelectPoi) {
                    map.getCanvas().style.cursor = 'pointer';
                }
            });
            map.on('mouseleave', 'pois-dot', () => {
                map.getCanvas().style.cursor = callbacks.current.onMapClick
                    ? 'crosshair'
                    : '';
            });
            map.on('moveend', emitView);

            if (callbacks.current.onMapClick) {
                map.getCanvas().style.cursor = 'crosshair';
            }

            // Atribuição recolhida no ícone (i): nos mapas pequenos tapava o ponto.
            container.current
                ?.querySelector('.maplibregl-ctrl-attrib')
                ?.classList.remove('maplibregl-compact-show');

            map.resize();
            setLoaded(true);
            emitView();
        });

        const observer = new ResizeObserver(() => map.resize());
        observer.observe(container.current);

        return () => {
            observer.disconnect();
            map.remove();
            mapRef.current = null;
            setLoaded(false);
        };
        // O mapa é criado uma vez; os dados são atualizados nos efeitos abaixo.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    useEffect(() => {
        const source = loaded
            ? (mapRef.current?.getSource('pois') as GeoJSONSource | undefined)
            : undefined;
        void source?.setData({
            type: 'FeatureCollection',
            features: pois
                .filter((p) => !groups || groups.includes(p.properties.group))
                .map((p) => ({
                    ...p,
                    properties: {
                        ...p.properties,
                        selected: p.id === selectedId,
                    },
                })),
        });
    }, [pois, groups, selectedId, loaded]);

    useEffect(() => {
        const source = loaded
            ? (mapRef.current?.getSource('marker') as GeoJSONSource | undefined)
            : undefined;
        void source?.setData(
            marker
                ? {
                      type: 'FeatureCollection',
                      features: [
                          {
                              type: 'Feature',
                              properties: {},
                              geometry: {
                                  type: 'Point',
                                  coordinates: [marker.lon, marker.lat],
                              },
                          },
                      ],
                  }
                : empty(),
        );
    }, [marker, loaded]);

    // Centrar num POI escolhido na lista.
    useEffect(() => {
        if (!loaded || !center) {
            return;
        }

        mapRef.current?.easeTo({
            center: [center.lon, center.lat],
            zoom: Math.max(mapRef.current.getZoom(), center.zoom ?? 14),
        });
    }, [center, loaded]);

    // O MapLibre põe `position: relative` no contentor: o posicionamento fica no div à volta.
    return (
        <div className={className}>
            <div ref={container} className="size-full" />
        </div>
    );
}

function empty(): GeoJSON.FeatureCollection {
    return { type: 'FeatureCollection', features: [] };
}
