import { mapLink } from '@/routes/pois';

export type LinkedPlace = {
    name: string | null;
    /** Nulos quando o link só traz o nome (partilhado do telemóvel). */
    lat: number | null;
    lon: number | null;
};

/** Lê um link do Google Maps ou do Apple Maps. */
export async function readMapLink(url: string): Promise<LinkedPlace> {
    const response = await fetch(mapLink.url({ query: { url } }), {
        headers: { Accept: 'application/json' },
    });

    if (!response.ok) {
        throw new Error(`Link do mapa: ${response.status}`);
    }

    return (await response.json()) as LinkedPlace;
}
