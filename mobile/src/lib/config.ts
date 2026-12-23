export const API_URL = (process.env.EXPO_PUBLIC_API_URL ?? 'https://james.ps.setuptech.dev').replace(/\/+$/, '');

const maptilerKey = process.env.EXPO_PUBLIC_MAPTILER_KEY;

/** Mapa "outdoor" do MapTiler; sem chave, o OpenStreetMap (só para desenvolvimento). */
export const MAP_STYLE = maptilerKey
    ? `https://api.maptiler.com/maps/outdoor-v2/style.json?key=${maptilerKey}`
    : {
          version: 8 as const,
          sources: {
              osm: {
                  type: 'raster' as const,
                  tiles: ['https://tile.openstreetmap.org/{z}/{x}/{y}.png'],
                  tileSize: 256,
                  attribution: '© OpenStreetMap contributors',
              },
          },
          layers: [
              { id: 'background', type: 'background' as const, paint: { 'background-color': '#E9EDE3' } },
              { id: 'osm', type: 'raster' as const, source: 'osm' },
          ],
      };
