import * as maplibregl from 'maplibre-gl';
import type { StyleSpecification } from 'maplibre-gl';
import workerUrl from 'maplibre-gl/dist/maplibre-gl-worker.mjs?url';

// Depois do bundle, o MapLibre não encontra o worker sozinho: indicamos o URL.
maplibregl.setWorkerUrl(workerUrl);

const maptilerKey = import.meta.env.VITE_MAPTILER_KEY as string | undefined;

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
