import { maptilerKey } from '@/lib/map-style';

export type FoundPlace = {
    name: string;
    /** Nome com o concelho e o país, para distinguir terras iguais. */
    detail: string;
    lat: number;
    lon: number;
};

/** A pesquisa de terras usa o MapTiler, como o mapa: sem chave, não há. */
export const canSearchPlaces = Boolean(maptilerKey);

/**
 * Terras e moradas em Portugal, Espanha e França, as mais perto primeiro.
 * Com `pois`, também sítios (cafés, capelas, parques), que a API não dá por omissão.
 */
export async function searchPlaces(
    text: string,
    near: { lat: number; lon: number },
    signal: AbortSignal,
    { pois = false }: { pois?: boolean } = {},
): Promise<FoundPlace[]> {
    const query = new URLSearchParams({
        key: maptilerKey ?? '',
        language: 'pt',
        country: 'pt,es,fr',
        proximity: `${near.lon.toFixed(4)},${near.lat.toFixed(4)}`,
        limit: '6',
        // Todos os tipos menos os países: é assim que os sítios também vêm.
        ...(pois ? { types: 'country', excludeTypes: 'true' } : {}),
    });
    const response = await fetch(
        `https://api.maptiler.com/geocoding/${encodeURIComponent(text)}.json?${query}`,
        { signal },
    );

    if (!response.ok) {
        throw new Error(`Pesquisa de terras: ${response.status}`);
    }

    const { features } = (await response.json()) as {
        features: {
            text: string;
            place_name: string;
            center: [number, number];
        }[];
    };

    return features.map((f) => ({
        name: f.text,
        detail: f.place_name,
        lon: f.center[0],
        lat: f.center[1],
    }));
}
