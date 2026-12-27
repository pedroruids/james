export type Coordinates = { lat: number; lon: number };

const DEGREES =
    /(\d{1,3}(?:[.,]\d+)?)\s*°\s*(?:(\d{1,2}(?:[.,]\d+)?)\s*['′’]\s*)?(?:(\d{1,2}(?:[.,]\d+)?)\s*(?:["″”]|'')\s*)?([NSEWO])/giu;

/**
 * Coordenadas escritas à mão ou copiadas de um mapa: `41.7326, -8.2615`,
 * `41,7326; -8,2615` ou `41°43'57.7"N 8°15'41.6"W`. Null se não forem.
 */
export function parseCoordinates(text: string): Coordinates | null {
    const value = text.trim();
    const parts = [...value.matchAll(DEGREES)];

    if (parts.length === 2) {
        const [a, b] = parts.map(([, d, m, s, side]) => {
            const size = number(d) + number(m) / 60 + number(s) / 3600;
            const letter = side.toUpperCase();

            return {
                isLat: 'NS'.includes(letter),
                // O de oeste, em português.
                value: 'SWO'.includes(letter) ? -size : size,
            };
        });

        return a.isLat && !b.isLat ? valid(a.value, b.value) : null;
    }

    const match =
        value.match(/^\(?(-?\d{1,3}\.\d+)\s*[,;\s]\s*(-?\d{1,3}\.\d+)\)?$/) ??
        value.match(
            /^\(?(-?\d{1,3},\d+)\s*(?:[;\s]|,\s)\s*(-?\d{1,3},\d+)\)?$/,
        );

    return match ? valid(number(match[1]), number(match[2])) : null;
}

function number(text: string | undefined): number {
    return text ? Number(text.replace(',', '.')) : 0;
}

function valid(lat: number, lon: number): Coordinates | null {
    return Math.abs(lat) <= 90 && Math.abs(lon) <= 180 ? { lat, lon } : null;
}
