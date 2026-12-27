import 'maplibre-gl/dist/maplibre-gl.css';
import * as maplibregl from 'maplibre-gl';
import type { GeoJSONSource } from 'maplibre-gl';
import { useEffect, useRef, useState } from 'react';
import { PLACE_LAYER, usePlaceDots } from '@/hooks/use-place-dots';
import type { PlaceLayer } from '@/hooks/use-place-dots';
import { entryStyles, legColors } from '@/lib/itinerary';
import { attachHoverMarker } from '@/lib/map-hover';
import { createMap, hideBasemapRoutes, mapStyle } from '@/lib/map-style';
import type { Bbox, EntryType, ItineraryLeg } from '@/types';

const PORTUGAL: Bbox = [-9.6, 36.9, -6.1, 42.2];

/** Um ponto no mapa: entrada do feed ou ponto de um Caminho. */
type MapDot = {
    id: number;
    type?: EntryType;
    lat: number | null;
    lon: number | null;
    color?: string;
    /** Sugestão (pequeno) ou já escolhido (com contorno amarelo). */
    look?: 'small' | 'chosen';
};

export type MapPlace = { lat: number; lon: number; name: string };

type Props = {
    legs: ItineraryLeg[];
    selectedId?: number | null;
    /** Abre já em cima do track selecionado, em vez de mostrar a rota toda. */
    focusSelected?: boolean;
    /** Destaca um track sem mudar a vista (ex.: rato por cima da etapa na lista). */
    highlightedId?: number | null;
    entries?: MapDot[];
    /** Ponto escolhido no mapa (ex.: para uma entrada do feed). */
    draftPoint?: { lat: number; lon: number } | null;
    /** Sítio que se está a ver antes de escolher: aparece com o nome, com a rota toda à vista. */
    preview?: MapPlace | null;
    /** Lista de sítios da página, com o que está em foco. Tem prioridade nos cliques. */
    places?: PlaceLayer;
    onSelectLeg?: (id: number) => void;
    onMapClick?: (point: { lat: number; lon: number }) => void;
    /** Carregar num ponto; tem prioridade sobre `onMapClick`. */
    onSelectEntry?: (id: number) => void;
    className?: string;
    /** Sem controlos nem interação (ex.: faixa de topo da página da rota). */
    static?: boolean;
};

/**
 * Mapa de uma rota: etapas a verde, variantes a laranja tracejado, o track
 * selecionado destacado, e as entradas do feed com local como pontos.
 */
export function LegsMap({
    legs,
    selectedId = null,
    highlightedId = null,
    focusSelected = false,
    entries = [],
    draftPoint = null,
    preview = null,
    places,
    onSelectLeg,
    onMapClick,
    onSelectEntry,
    className,
    static: isStatic = false,
}: Props) {
    const container = useRef<HTMLDivElement>(null);
    const mapRef = useRef<maplibregl.Map | null>(null);
    const [loaded, setLoaded] = useState(false);
    const picksPoint = places?.onPoint !== undefined;
    const callbacks = useRef({
        onSelectLeg,
        onMapClick,
        onSelectEntry,
        picksPoint,
    });
    callbacks.current = { onSelectLeg, onMapClick, onSelectEntry, picksPoint };

    // Cria o mapa uma vez.
    useEffect(() => {
        if (!container.current) {
            return;
        }

        const map = createMap({
            container: container.current,
            style: mapStyle,
            bounds: unionBbox(legs) ?? PORTUGAL,
            fitBoundsOptions: { padding: 40, maxZoom: 14 },
            interactive: !isStatic,
            attributionControl: { compact: true },
        });

        if (!map) {
            return;
        }

        mapRef.current = map;
        hideBasemapRoutes(map);

        if (!isStatic) {
            map.addControl(new maplibregl.NavigationControl(), 'top-right');
            map.addControl(new maplibregl.ScaleControl({ unit: 'metric' }));
        }

        map.on('load', () => {
            map.addSource('legs', { type: 'geojson', data: emptyCollection() });
            map.addSource('entries', {
                type: 'geojson',
                data: emptyCollection(),
            });
            map.addSource('draft', {
                type: 'geojson',
                data: emptyCollection(),
            });

            map.addLayer({
                id: 'legs-casing',
                type: 'line',
                source: 'legs',
                layout: { 'line-cap': 'round', 'line-join': 'round' },
                paint: {
                    'line-color': '#ffffff',
                    'line-width': ['case', ['get', 'selected'], 10, 7],
                },
            });
            map.addLayer({
                id: 'legs-line',
                type: 'line',
                source: 'legs',
                layout: { 'line-cap': 'round', 'line-join': 'round' },
                paint: {
                    'line-color': [
                        'case',
                        ['get', 'selected'],
                        legColors.selected,
                        ['==', ['get', 'kind'], 'optional'],
                        legColors.optional,
                        legColors.stage,
                    ],
                    'line-width': ['case', ['get', 'selected'], 6, 4],
                    'line-opacity': ['case', ['get', 'dimmed'], 0.45, 1],
                    'line-dasharray': [
                        'case',
                        ['==', ['get', 'kind'], 'optional'],
                        ['literal', [2, 1.5]],
                        ['literal', [1, 0]],
                    ],
                },
            });
            map.addLayer({
                id: 'entries-dot',
                type: 'circle',
                source: 'entries',
                paint: {
                    'circle-radius': [
                        'match',
                        ['get', 'look'],
                        'small',
                        5,
                        'chosen',
                        9,
                        7,
                    ],
                    'circle-color': ['get', 'color'],
                    'circle-stroke-color': [
                        'match',
                        ['get', 'look'],
                        'chosen',
                        legColors.selected,
                        '#ffffff',
                    ],
                    'circle-stroke-width': [
                        'match',
                        ['get', 'look'],
                        'small',
                        1.5,
                        'chosen',
                        3.5,
                        2.5,
                    ],
                },
            });
            map.addLayer({
                id: 'draft-dot',
                type: 'circle',
                source: 'draft',
                paint: {
                    'circle-radius': 9,
                    'circle-color': '#17211b',
                    'circle-stroke-color': legColors.selected,
                    'circle-stroke-width': 3,
                },
            });

            map.on('click', (event) => {
                if (
                    callbacks.current.picksPoint ||
                    (map.getLayer(PLACE_LAYER) &&
                        map.queryRenderedFeatures(event.point, {
                            layers: [PLACE_LAYER],
                        }).length > 0)
                ) {
                    return;
                }

                const dot = map.queryRenderedFeatures(event.point, {
                    layers: ['entries-dot'],
                })[0]?.properties?.id as number | undefined;

                if (dot !== undefined && callbacks.current.onSelectEntry) {
                    callbacks.current.onSelectEntry(dot);

                    return;
                }

                const hit = map.queryRenderedFeatures(event.point, {
                    layers: ['legs-line'],
                })[0];
                const legId = hit?.properties?.id as number | undefined;

                if (
                    legId &&
                    callbacks.current.onSelectLeg &&
                    !callbacks.current.onMapClick
                ) {
                    callbacks.current.onSelectLeg(legId);

                    return;
                }

                callbacks.current.onMapClick?.({
                    lat: event.lngLat.lat,
                    lon: event.lngLat.lng,
                });
            });
            map.on('mouseenter', 'entries-dot', () => {
                if (callbacks.current.onSelectEntry) {
                    map.getCanvas().style.cursor = 'pointer';
                }
            });
            map.on('mouseleave', 'entries-dot', () => {
                map.getCanvas().style.cursor = '';
            });
            map.on('mouseenter', 'legs-line', () => {
                if (callbacks.current.onSelectLeg) {
                    map.getCanvas().style.cursor = 'pointer';
                }
            });
            map.on('mouseleave', 'legs-line', () => {
                map.getCanvas().style.cursor = '';
            });

            map.resize();
            setLoaded(true);
        });

        // O contentor pode mudar de tamanho depois de o mapa nascer (layout, sidebar).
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

    // Linhas dos tracks.
    const activeId = highlightedId ?? selectedId;
    useEffect(() => {
        const source = loaded
            ? (mapRef.current?.getSource('legs') as GeoJSONSource | undefined)
            : undefined;
        void source?.setData({
            type: 'FeatureCollection',
            features: legs
                .filter((leg) => leg.track.geometry)
                .map((leg) => ({
                    type: 'Feature',
                    properties: {
                        id: leg.id,
                        kind: leg.kind,
                        selected: leg.id === activeId,
                        dimmed: activeId !== null && leg.id !== activeId,
                    },
                    geometry: leg.track.geometry!,
                })),
        });
    }, [legs, activeId, loaded]);

    // Ajusta a vista quando a lista de tracks muda (ex.: um track novo).
    const legIds = legs.map((l) => l.id).join(',');
    useEffect(() => {
        const focused = focusSelected
            ? legs.filter((l) => l.id === selectedId)
            : [];
        const bounds = unionBbox(focused) ?? unionBbox(legs);

        if (loaded && bounds) {
            mapRef.current?.fitBounds(bounds, {
                padding: 40,
                maxZoom: 14,
                duration: 0,
            });
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [legIds, loaded]);

    // Entradas do feed com local.
    useEffect(() => {
        const source = loaded
            ? (mapRef.current?.getSource('entries') as
                  | GeoJSONSource
                  | undefined)
            : undefined;
        void source?.setData({
            type: 'FeatureCollection',
            features: entries
                .filter((e) => e.lat !== null && e.lon !== null)
                .map((e) => ({
                    type: 'Feature',
                    properties: {
                        id: e.id,
                        color: e.color ?? entryStyles[e.type ?? 'note'].fg,
                        look: e.look ?? 'normal',
                    },
                    geometry: { type: 'Point', coordinates: [e.lon!, e.lat!] },
                })),
        });
    }, [entries, loaded]);

    // Ponto escolhido para a próxima entrada.
    useEffect(() => {
        const source = loaded
            ? (mapRef.current?.getSource('draft') as GeoJSONSource | undefined)
            : undefined;
        void source?.setData(
            draftPoint
                ? {
                      type: 'FeatureCollection',
                      features: [
                          {
                              type: 'Feature',
                              properties: {},
                              geometry: {
                                  type: 'Point',
                                  coordinates: [draftPoint.lon, draftPoint.lat],
                              },
                          },
                      ],
                  }
                : emptyCollection(),
        );
    }, [draftPoint, loaded]);

    // Sítio em vista: o nome por cima do ponto e o mapa a mostrar também a rota.
    const previewKey = preview
        ? `${preview.lat},${preview.lon},${preview.name}`
        : null;
    const hadPreview = useRef(false);
    useEffect(() => {
        const map = mapRef.current;

        if (!loaded || !map || (!preview && !hadPreview.current)) {
            return;
        }

        hadPreview.current = preview !== null;
        const route = unionBbox(legs);

        if (!preview) {
            if (route) {
                map.fitBounds(route, { padding: 40, maxZoom: 14 });
            }

            return;
        }

        const { lat, lon, name } = preview;
        const marker = new maplibregl.Marker({ color: '#b4501c' })
            .setLngLat([lon, lat])
            .addTo(map);
        const label = new maplibregl.Popup({
            closeButton: false,
            closeOnClick: false,
            anchor: 'top',
            offset: 8,
            className: 'text-sm font-semibold',
        })
            .setLngLat([lon, lat])
            .setText(name)
            .addTo(map);
        const box = route ?? [lon, lat, lon, lat];
        map.fitBounds(
            [
                Math.min(box[0], lon),
                Math.min(box[1], lat),
                Math.max(box[2], lon),
                Math.max(box[3], lat),
            ],
            { padding: 60, maxZoom: 12 },
        );

        return () => {
            marker.remove();
            label.remove();
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [previewKey, legIds, loaded]);

    // Centra no track selecionado quando a seleção muda (no início mostra a rota toda).
    const previousSelected = useRef(selectedId);
    useEffect(() => {
        if (!loaded || previousSelected.current === selectedId) {
            return;
        }

        previousSelected.current = selectedId;
        const leg = legs.find((l) => l.id === selectedId);

        if (leg?.track.bbox) {
            mapRef.current?.fitBounds(leg.track.bbox, {
                padding: 60,
                maxZoom: 14,
            });
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [selectedId, loaded]);

    usePlaceDots(mapRef, loaded, places);

    // O MapLibre põe `position: relative` no contentor, por isso o
    // posicionamento (ex.: absolute) fica num div à volta.
    return (
        <div className={className}>
            <div ref={container} className="h-full w-full" />
        </div>
    );
}

function emptyCollection(): GeoJSON.FeatureCollection {
    return { type: 'FeatureCollection', features: [] };
}

function unionBbox(legs: ItineraryLeg[]): Bbox | null {
    const boxes = legs
        .map((l) => l.track.bbox)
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
