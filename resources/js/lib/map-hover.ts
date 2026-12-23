import * as maplibregl from 'maplibre-gl';

/** Ponto [lon, lat] apontado fora do mapa (ex.: no perfil de altimetria). */
export type HoverPoint = [number, number] | null;

const listeners = new Set<(point: HoverPoint) => void>();

/** Avisa os mapas da página do ponto apontado (null quando o rato sai). */
export function publishHoverPoint(point: HoverPoint): void {
    listeners.forEach((listener) => listener(point));
}

/**
 * Mostra um pino no mapa no ponto apontado no perfil de altimetria.
 * Devolve a função que o desliga (chamar antes de `map.remove()`).
 */
export function attachHoverMarker(map: maplibregl.Map): () => void {
    const marker = new maplibregl.Marker({ color: '#1E4634' });
    let shown = false;

    const listener = (point: HoverPoint) => {
        if (!point) {
            marker.remove();
            shown = false;

            return;
        }

        marker.setLngLat(point);

        if (!shown) {
            marker.addTo(map);
            shown = true;
        }
    };

    listeners.add(listener);

    return () => {
        listeners.delete(listener);
        marker.remove();
    };
}
