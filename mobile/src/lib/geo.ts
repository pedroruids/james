import type { Bounds, Coordinate, LngLat } from './types';

const EARTH_RADIUS_M = 6371008.8;
const RAD = Math.PI / 180;

/** Distância em metros entre dois pontos [lon, lat]. */
export function distance(a: Coordinate | LngLat, b: Coordinate | LngLat): number {
    const dLat = (b[1] - a[1]) * RAD;
    const dLon = (b[0] - a[0]) * RAD;
    const h =
        Math.sin(dLat / 2) ** 2 + Math.cos(a[1] * RAD) * Math.cos(b[1] * RAD) * Math.sin(dLon / 2) ** 2;

    return 2 * EARTH_RADIUS_M * Math.asin(Math.min(1, Math.sqrt(h)));
}

/** Rumo de `a` para `b`, em graus (0 = norte, 90 = este). */
export function bearing(a: Coordinate | LngLat, b: Coordinate | LngLat): number {
    const dLon = (b[0] - a[0]) * RAD;
    const y = Math.sin(dLon) * Math.cos(b[1] * RAD);
    const x =
        Math.cos(a[1] * RAD) * Math.sin(b[1] * RAD) -
        Math.sin(a[1] * RAD) * Math.cos(b[1] * RAD) * Math.cos(dLon);

    return (Math.atan2(y, x) / RAD + 360) % 360;
}

/** Diferença entre dois rumos, de -180 (esquerda) a 180 (direita). */
export function turnAngle(from: number, to: number): number {
    return ((to - from + 540) % 360) - 180;
}

/** Distância acumulada (metros) em cada ponto da linha. */
export function cumulative(line: Coordinate[]): number[] {
    const out: number[] = [];
    let total = 0;

    line.forEach((point, i) => {
        if (i > 0) {
            total += distance(line[i - 1], point);
        }
        out.push(total);
    });

    return out;
}

export function boundsOf(points: (Coordinate | LngLat)[]): Bounds | null {
    if (points.length === 0) {
        return null;
    }

    const box: Bounds = [Infinity, Infinity, -Infinity, -Infinity];
    for (const [lon, lat] of points) {
        box[0] = Math.min(box[0], lon);
        box[1] = Math.min(box[1], lat);
        box[2] = Math.max(box[2], lon);
        box[3] = Math.max(box[3], lat);
    }

    return box;
}

export function mergeBounds(list: (Bounds | null | undefined)[]): Bounds | null {
    return boundsOf(
        list.flatMap((b): LngLat[] => (b ? [[b[0], b[1]], [b[2], b[3]]] : [])),
    );
}

/** Aumenta a caixa `meters` para cada lado. */
export function growBounds([west, south, east, north]: Bounds, meters: number): Bounds {
    const lat = meters / 111320;
    const lon = lat / Math.max(0.01, Math.cos(((south + north) / 2) * RAD));

    return [west - lon, south - lat, east + lon, north + lat];
}

export type Projection = {
    /** Metros desde o início da linha. */
    along: number;
    /** Metros até à linha. */
    offset: number;
    /** Índice do segmento onde calhou. */
    index: number;
};

/**
 * Ponto da linha mais perto de `point`. Com `range`, só procura entre essas
 * distâncias (metros desde o início): num trilho que passa duas vezes no mesmo
 * sítio, evita saltar para a outra passagem.
 */
export function projectOnLine(
    point: Coordinate | LngLat,
    line: Coordinate[],
    distances: number[],
    range?: [from: number, to: number],
): Projection | null {
    let best: Projection | null = null;
    const kx = Math.cos(point[1] * RAD) * RAD * EARTH_RADIUS_M;
    const ky = RAD * EARTH_RADIUS_M;

    for (let i = 0; i < line.length - 1; i++) {
        if (range && (distances[i + 1] < range[0] || distances[i] > range[1])) {
            continue;
        }

        // Plano local em metros, com a origem no ponto.
        const ax = (line[i][0] - point[0]) * kx;
        const ay = (line[i][1] - point[1]) * ky;
        const dx = (line[i + 1][0] - line[i][0]) * kx;
        const dy = (line[i + 1][1] - line[i][1]) * ky;
        const length2 = dx * dx + dy * dy;
        const t = length2 === 0 ? 0 : Math.max(0, Math.min(1, -(ax * dx + ay * dy) / length2));
        const offset = Math.hypot(ax + t * dx, ay + t * dy);

        if (!best || offset < best.offset) {
            best = { along: distances[i] + t * (distances[i + 1] - distances[i]), offset, index: i };
        }
    }

    return best;
}

/** Ponto da linha a `along` metros do início (altitude interpolada). */
export function pointAt(line: Coordinate[], distances: number[], along: number): Coordinate {
    const last = line.length - 1;

    if (along <= 0) {
        return line[0];
    }
    if (along >= distances[last]) {
        return line[last];
    }

    let low = 0;
    let high = last;
    while (high - low > 1) {
        const mid = (low + high) >> 1;
        if (distances[mid] <= along) {
            low = mid;
        } else {
            high = mid;
        }
    }

    const span = distances[high] - distances[low];
    const t = span === 0 ? 0 : (along - distances[low]) / span;
    const mix = (a: number, b: number) => a + (b - a) * t;

    return [
        mix(line[low][0], line[high][0]),
        mix(line[low][1], line[high][1]),
        mix(line[low][2] ?? 0, line[high][2] ?? 0),
    ];
}

/**
 * Subida e descida acumuladas, ignorando oscilações menores do que `threshold`
 * metros (o servidor usa 3 m; o GPS do telemóvel precisa de mais).
 */
export function elevationGain(elevations: number[], threshold = 3): { gain: number; loss: number } {
    let gain = 0;
    let loss = 0;
    let reference: number | null = null;

    for (const elevation of elevations) {
        if (reference === null) {
            reference = elevation;
        } else if (elevation - reference >= threshold) {
            gain += elevation - reference;
            reference = elevation;
        } else if (reference - elevation >= threshold) {
            loss += reference - elevation;
            reference = elevation;
        }
    }

    return { gain, loss };
}
