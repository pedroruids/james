import * as maplibregl from 'maplibre-gl';
import type { StyleSpecification } from 'maplibre-gl';
import workerUrl from 'maplibre-gl/dist/maplibre-gl-worker.mjs?url';

// Depois do bundle, o MapLibre não encontra o worker sozinho: indicamos o URL.
maplibregl.setWorkerUrl(workerUrl);

export const maptilerKey = import.meta.env.VITE_MAPTILER_KEY as
    | string
    | undefined;

/**
 * Com VITE_MAPTILER_KEY usa o mapa "outdoor" do MapTiler (relevo, trilhos).
 * Sem chave, usa os tiles raster do OpenStreetMap: só para desenvolvimento.
 */
export const mapStyle: string | StyleSpecification = maptilerKey
    ? `https://api.maptiler.com/maps/outdoor-v2/style.json?key=${maptilerKey}`
    : {
          version: 8,
          sources: {
              osm: {
                  type: 'raster',
                  tiles: ['https://tile.openstreetmap.org/{z}/{x}/{y}.png'],
                  tileSize: 256,
                  attribution: '© OpenStreetMap contributors',
              },
          },
          layers: [{ id: 'osm', type: 'raster', source: 'osm' }],
      };

/**
 * Cria o mapa sem deixar um erro do MapLibre (ex.: browser sem WebGL2) deitar abaixo
 * a página inteira: nesse caso mostra uma mensagem no lugar do mapa e devolve null.
 * Erros a carregar o estilo (chave do MapTiler, rede) também aparecem por cima do mapa.
 */
export function createMap(
    options: maplibregl.MapOptions,
): maplibregl.Map | null {
    const container = options.container as HTMLElement;
    let map: maplibregl.Map;

    try {
        map = new maplibregl.Map(options);
    } catch (error) {
        console.error(error);
        showMapMessage(
            container,
            isWebGlError(error)
                ? 'O mapa precisa de WebGL2, que este browser não tem ativo. Experimenta outro browser ou ativa a aceleração gráfica.'
                : `Não foi possível abrir o mapa: ${errorText(error)}`,
        );

        return null;
    }

    let styleLoaded = false;
    map.once('style.load', () => {
        styleLoaded = true;
        container.querySelector('[data-map-message]')?.remove();
    });
    map.on('error', (event) => {
        console.error(event.error);

        if (!styleLoaded) {
            showMapMessage(
                container,
                `Não foi possível carregar o mapa base: ${errorText(event.error)}`,
            );
        }
    });

    return map;
}

/**
 * O mapa "outdoor" do MapTiler desenha os percursos pedestres e de bicicleta do OSM
 * (camada `trail` do esquema Outdoor), muitos a vermelho pela marcação osmc:symbol,
 * parecidos com os nossos trilhos: no mapa de um trilho pareciam vários. Esconde-os.
 */
export function hideBasemapRoutes(map: maplibregl.Map): void {
    const hide = () => {
        for (const layer of map.getStyle()?.layers ?? []) {
            if ('source-layer' in layer && layer['source-layer'] === 'trail') {
                map.setLayoutProperty(layer.id, 'visibility', 'none');
            }
        }
    };

    if (map.isStyleLoaded()) {
        hide();
    }

    map.on('style.load', hide);
}

function showMapMessage(container: HTMLElement, text: string): void {
    container.querySelector('[data-map-message]')?.remove();

    if (getComputedStyle(container).position === 'static') {
        container.style.position = 'relative';
    }

    const box = document.createElement('div');
    box.dataset.mapMessage = '';
    box.setAttribute('role', 'alert');
    box.className =
        'absolute inset-0 z-10 flex items-center justify-center bg-muted p-6 text-center text-sm text-muted-foreground';
    box.textContent = text;
    container.appendChild(box);
}

function isWebGlError(error: unknown): boolean {
    return /webgl/i.test(errorText(error));
}

function errorText(error: unknown): string {
    if (error instanceof Error) {
        return error.message;
    }

    if (typeof error === 'string' && error !== '') {
        return error;
    }

    return 'erro desconhecido';
}
