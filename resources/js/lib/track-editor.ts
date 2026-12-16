/** Ponto [lon, lat] ou [lon, lat, altitude]. */
export type Coordinate = number[];

export type DrawnSegment = {
    kind: 'drawn';
    /** [lon, lat] ou, quando encaixado nos caminhos, [lon, lat, altitude]. */
    points: Coordinate[];
    /** Pontos vindos do encaixe nos caminhos (BRouter). */
    snapped?: boolean;
};

/** Configuração do encaixe nos caminhos (props da página). */
export type RoutingOptions = {
    available: boolean;
    profile: string;
    profiles: { value: string; label: string }[];
};

export type ReusedSegment = {
    kind: 'reused';
    track_id: number;
    track_name: string;
    author: string;
    from: [number, number];
    to: [number, number];
    reversed: boolean;
    coordinates: Coordinate[];
};

export type EditorSegment = DrawnSegment | ReusedSegment;

/** Trilho que se pode reutilizar (devolvido por tracks/editor/trilhos). */
export type CandidateTrack = {
    id: number;
    name: string;
    author: string;
    mine: boolean;
    distance_m: number;
    geometry: { type: 'LineString'; coordinates: Coordinate[] } | null;
};

export function segmentCoordinates(segment: EditorSegment): Coordinate[] {
    return segment.kind === 'drawn' ? segment.points : segment.coordinates;
}

/** Último ponto da linha até agora (onde o próximo troço começa). */
export function lastPoint(segments: EditorSegment[]): Coordinate | null {
    for (let i = segments.length - 1; i >= 0; i--) {
        const coords = segmentCoordinates(segments[i]);
        if (coords.length) {
            return coords[coords.length - 1];
        }
    }

    return null;
}

/**
 * Linha de cada troço já ligada ao fim do anterior, para o mapa
 * (um troço desenhado começa onde acabou o anterior).
 */
export function joinedSegments(segments: EditorSegment[]): Coordinate[][] {
    const lines: Coordinate[][] = [];
    let previous: Coordinate | null = null;

    for (const segment of segments) {
        const coords = segmentCoordinates(segment);
        lines.push(previous ? [previous, ...coords] : coords);
        previous = coords.length ? coords[coords.length - 1] : previous;
    }

    return lines;
}

/** Chave de uma reta desenhada (do ponto a ao ponto b). */
export function legKey(a: Coordinate, b: Coordinate): string {
    return `${a[0].toFixed(6)},${a[1].toFixed(6)}>${b[0].toFixed(6)},${b[1].toFixed(6)}`;
}

/**
 * Retas desenhadas com altitude do modelo de terreno (um ponto a cada 25 m),
 * vindas de tracks/editor/altitude, por legKey().
 */
export type LegElevations = Record<string, Coordinate[]>;

/**
 * A linha completa. As retas desenhadas usam a altitude do terreno quando já
 * a temos (legs); o resto é interpolado a partir dos pontos com altitude.
 */
export function composedLine(
    segments: EditorSegment[],
    legs: LegElevations = {},
): Coordinate[] {
    const line: Coordinate[] = [];

    for (const segment of segments) {
        let coords = segmentCoordinates(segment);

        if (segment.kind === 'drawn' && !segment.snapped) {
            const expanded: Coordinate[] = [];
            let previous: Coordinate | undefined = line[line.length - 1];

            for (const p of coords) {
                const leg = previous ? legs[legKey(previous, p)] : undefined;
                expanded.push(...(leg ? leg.slice(1) : [p]));
                previous = p;
            }

            coords = expanded;
        }

        for (const c of coords) {
            const last = line[line.length - 1];
            if (last && haversine(last, c) < 0.05) {
                if (last[2] === undefined && c[2] !== undefined) {
                    line[line.length - 1] = c;
                }
                continue;
            }
            line.push(c);
        }
    }

    return fillElevations(line);
}

export function fillElevations(line: Coordinate[]): Coordinate[] {
    const known = line
        .map((c, i) => (c[2] === undefined ? -1 : i))
        .filter((i) => i >= 0);

    if (known.length === 0 || known.length === line.length) {
        return line;
    }

    const along = [0];
    for (let i = 1; i < line.length; i++) {
        along.push(along[i - 1] + haversine(line[i - 1], line[i]));
    }

    return line.map((c, i) => {
        if (c[2] !== undefined) {
            return c;
        }

        const before = [...known].reverse().find((k) => k < i);
        const after = known.find((k) => k > i);

        if (before !== undefined && after !== undefined) {
            const span = along[after] - along[before];
            const t = span > 0 ? (along[i] - along[before]) / span : 0;

            return [
                c[0],
                c[1],
                line[before][2] + (line[after][2] - line[before][2]) * t,
            ];
        }

        return [c[0], c[1], line[(before ?? after) as number][2]];
    });
}

export function lineDistance(line: Coordinate[]): number {
    let distance = 0;
    for (let i = 1; i < line.length; i++) {
        distance += haversine(line[i - 1], line[i]);
    }

    return distance;
}

/** Subida e descida acumuladas, com o mesmo limiar (3 m) do servidor. */
export function gainAndLoss(line: Coordinate[]): {
    gain: number | null;
    loss: number | null;
} {
    const elevations = line
        .map((c) => c[2])
        .filter((e): e is number => e !== undefined);

    if (elevations.length < 2) {
        return { gain: null, loss: null };
    }

    let gain = 0;
    let loss = 0;
    let reference = elevations[0];

    for (const e of elevations) {
        const delta = e - reference;
        if (delta >= 3) {
            gain += delta;
            reference = e;
        } else if (delta <= -3) {
            loss -= delta;
            reference = e;
        }
    }

    return { gain, loss };
}

export function haversine(a: Coordinate, b: Coordinate): number {
    const rad = Math.PI / 180;
    const dLat = (b[1] - a[1]) * rad;
    const dLon = (b[0] - a[0]) * rad;
    const h =
        Math.sin(dLat / 2) ** 2 +
        Math.cos(a[1] * rad) * Math.cos(b[1] * rad) * Math.sin(dLon / 2) ** 2;

    return 2 * 6371008.8 * Math.asin(Math.min(1, Math.sqrt(h)));
}

/** O que vai para o servidor: só o necessário para refazer a linha. */
export function payloadSegments(segments: EditorSegment[]) {
    return segments.map((s) =>
        s.kind === 'drawn'
            ? {
                  kind: s.kind,
                  points: s.points.map((p) => [p[0], p[1]]),
              }
            : { kind: s.kind, track_id: s.track_id, from: s.from, to: s.to },
    );
}
