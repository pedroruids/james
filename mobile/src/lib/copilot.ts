import { bearing, cumulative, distance, elevationGain, pointAt, projectOnLine, turnAngle } from './geo';
import { shortDistance } from './format';
import type { Coordinate, LngLat } from './types';

/**
 * O co-piloto: a partir do trilho a seguir e da posição, diz quanto falta, a
 * próxima viragem, a próxima subida e o que há a seguir no caminho. Só cálculo,
 * sem GPS nem ecrã, para se poder testar.
 */

export type Mode = 'foot' | 'bike';

/** Ritmo base em plano (km/h) e metros de subida que custam o mesmo que 1 km. */
const PACE: Record<Mode, { kmh: number; climbPerKm: number }> = {
    foot: { kmh: 4.5, climbPerKm: 100 },
    bike: { kmh: 16, climbPerKm: 40 },
};

export const OFF_ROUTE_M = 60;

export type RoutePoi = {
    id: number;
    name: string;
    category: string;
    categoryName: string;
    group: string;
    stamps: boolean;
    lngLat: LngLat;
    /** Metros desde o início do trilho. */
    along: number;
    /** Metros até ao trilho. */
    detour: number;
};

export type Climb = { start: number; end: number; gain: number; grade: number };
export type Turn = { at: number; angle: number };

export type FollowRoute = {
    line: Coordinate[];
    distances: number[];
    length: number;
    climbs: Climb[];
    turns: Turn[];
    pois: RoutePoi[];
};

export type Guidance = {
    along: number;
    offset: number;
    offRoute: boolean;
    remaining: number;
    climbLeft: number;
    /** Segundos até ao fim, ao ritmo do modo escolhido. */
    eta: number;
    nextTurn: { distance: number; angle: number } | null;
    nextClimb: (Climb & { distance: number }) | null;
    nextPoi: (RoutePoi & { distance: number }) | null;
    finished: boolean;
};

export function buildRoute(line: Coordinate[], pois: Omit<RoutePoi, 'along' | 'detour'>[] = []): FollowRoute {
    const distances = cumulative(line);
    const length = distances[distances.length - 1] ?? 0;

    return {
        line,
        distances,
        length,
        climbs: findClimbs(line, distances),
        turns: findTurns(line, distances),
        pois: placeOnRoute(line, distances, pois),
    };
}

/** Ordena os sítios pela ordem em que aparecem no trilho e mede o desvio. */
export function placeOnRoute(
    line: Coordinate[],
    distances: number[],
    pois: Omit<RoutePoi, 'along' | 'detour'>[],
    maxDetour = 1000,
): RoutePoi[] {
    return pois
        .flatMap((poi) => {
            const hit = projectOnLine(poi.lngLat, line, distances);

            return hit && hit.offset <= maxDetour ? [{ ...poi, along: hit.along, detour: hit.offset }] : [];
        })
        .sort((a, b) => a.along - b.along);
}

/** Altitudes de 50 em 50 metros, suavizadas para as subidas não se partirem. */
function sampleElevations(line: Coordinate[], distances: number[], step: number): number[] {
    const length = distances[distances.length - 1] ?? 0;
    const raw: number[] = [];

    for (let d = 0; d <= length; d += step) {
        raw.push(pointAt(line, distances, d)[2] ?? 0);
    }

    return raw.map((_, i) => {
        const window = raw.slice(Math.max(0, i - 2), i + 3);

        return window.reduce((sum, v) => sum + v, 0) / window.length;
    });
}

/** Subidas que merecem aviso: pelo menos 40 m de desnível e 4 % de inclinação média. */
export function findClimbs(line: Coordinate[], distances: number[]): Climb[] {
    const step = 50;
    const elevations = sampleElevations(line, distances, step);
    const climbs: Climb[] = [];
    let bottom = 0;
    let top = 0;

    const close = () => {
        // 200 m seguidos quase planos no arranque ainda não são a subida.
        while (top - bottom > 4 && elevations[bottom + 4] - elevations[bottom] < 4) {
            bottom++;
        }

        const gain = elevations[top] - elevations[bottom];
        const run = (top - bottom) * step;
        if (gain >= 40 && gain / run >= 0.04) {
            climbs.push({ start: bottom * step, end: top * step, gain, grade: gain / run });
        }
    };

    for (let i = 1; i < elevations.length; i++) {
        if (elevations[i] <= elevations[bottom]) {
            // Só há subida por fechar se já tínhamos ido acima do fundo.
            if (top > bottom) {
                close();
            }
            bottom = i;
            top = i;
        } else if (elevations[i] > elevations[top]) {
            top = i;
        } else if (elevations[top] - elevations[i] > 10) {
            // Desceu mais de 10 m desde o alto: a subida acabou lá em cima.
            close();
            bottom = i;
            top = i;
        }
    }
    close();

    return climbs;
}

/**
 * Viragens: o rumo muda mais de 50° entre os 25 m antes e os 25 m depois.
 * Vem só da linha (não sabe de cruzamentos), por isso também apanha curvas apertadas.
 */
export function findTurns(line: Coordinate[], distances: number[]): Turn[] {
    const length = distances[distances.length - 1] ?? 0;
    const reach = 25;
    const step = 5;
    const turns: Turn[] = [];
    let best: Turn | null = null;

    for (let d = reach; d <= length - reach; d += step) {
        const here = pointAt(line, distances, d);
        const angle = turnAngle(
            bearing(pointAt(line, distances, d - reach), here),
            bearing(here, pointAt(line, distances, d + reach)),
        );

        if (Math.abs(angle) >= 50) {
            if (!best || Math.abs(angle) > Math.abs(best.angle)) {
                best = { at: d, angle };
            }
        } else if (best) {
            turns.push(best);
            best = null;
        }
    }
    if (best) {
        turns.push(best);
    }

    return turns;
}

/** Segundos para percorrer `meters` com `gain` metros de subida. */
export function travelTime(meters: number, gain: number, mode: Mode): number {
    const { kmh, climbPerKm } = PACE[mode];

    return ((meters / 1000 + gain / climbPerKm) / kmh) * 3600;
}

export function climbBetween(route: FollowRoute, from: number): number {
    const elevations = route.line.filter((_, i) => route.distances[i] >= from).map((c) => c[2] ?? 0);

    return elevationGain([pointAt(route.line, route.distances, from)[2] ?? 0, ...elevations]).gain;
}

/**
 * Onde vamos no trilho. `previous` são os metros da última posição: procura-se
 * primeiro à volta deles e só depois no trilho todo.
 */
export function locate(
    route: FollowRoute,
    position: LngLat,
    previous: number | null,
): { along: number; offset: number } | null {
    if (previous !== null) {
        const near = projectOnLine(position, route.line, route.distances, [previous - 150, previous + 600]);
        if (near && near.offset <= OFF_ROUTE_M) {
            return near;
        }
    }

    return projectOnLine(position, route.line, route.distances);
}

export function guide(route: FollowRoute, position: LngLat, previous: number | null, mode: Mode): Guidance | null {
    const here = locate(route, position, previous);
    if (!here) {
        return null;
    }

    const { along, offset } = here;
    const remaining = Math.max(0, route.length - along);
    const climbLeft = climbBetween(route, along);
    const turn = route.turns.find((t) => t.at > along + 5);
    const climb = route.climbs.find((c) => c.start > along);
    const poi = route.pois.find((p) => p.along > along + 20 && p.detour <= 300);

    return {
        along,
        offset,
        offRoute: offset > OFF_ROUTE_M,
        remaining,
        climbLeft,
        eta: travelTime(remaining, climbLeft, mode),
        nextTurn: turn ? { distance: turn.at - along, angle: turn.angle } : null,
        nextClimb: climb ? { ...climb, distance: climb.start - along } : null,
        nextPoi: poi ? { ...poi, distance: poi.along - along } : null,
        // Num trilho circular o fim é o início: só conta depois de andar.
        finished: remaining < 40 && offset <= OFF_ROUTE_M && (previous ?? 0) > route.length * 0.5,
    };
}

export function turnText(angle: number): string {
    const side = angle < 0 ? 'esquerda' : 'direita';

    return Math.abs(angle) > 130 ? `Volta apertada à ${side}` : `Vira à ${side}`;
}

export type Alert = { key: string; kind: 'turn' | 'climb' | 'off' | 'back' | 'end'; text: string; speech: string };

export type AlertOptions = { climbs: boolean };

/**
 * Avisos a dar agora. `given` guarda os que já foram dados, para não repetir.
 */
export function alertsFor(
    route: FollowRoute,
    guidance: Guidance,
    given: Set<string>,
    mode: Mode,
    options: AlertOptions,
): Alert[] {
    const alerts: Alert[] = [];
    const add = (alert: Alert) => {
        if (!given.has(alert.key)) {
            given.add(alert.key);
            alerts.push(alert);
        }
    };

    if (guidance.offRoute) {
        // Volta a avisar se sair outra vez, depois de regressar.
        given.delete('back');
        const text = `Saíste do trilho: está a ${shortDistance(guidance.offset)}`;
        add({ key: 'off', kind: 'off', text, speech: spoken(text) });

        return alerts;
    }

    if (given.has('off')) {
        given.delete('off');
        add({ key: 'back', kind: 'back', text: 'Estás de volta ao trilho', speech: 'Estás de volta ao trilho.' });
    }

    if (guidance.finished) {
        add({ key: 'end', kind: 'end', text: 'Chegaste ao fim do trilho', speech: 'Chegaste ao fim do trilho.' });

        return alerts;
    }

    const turn = guidance.nextTurn;
    if (turn && turn.distance <= (mode === 'bike' ? 150 : 60)) {
        const text = `${turnText(turn.angle)} daqui a ${shortDistance(turn.distance)}`;
        add({ key: `turn-${Math.round(guidance.along + turn.distance)}`, kind: 'turn', text, speech: spoken(text) });
    }

    const climb = guidance.nextClimb;
    if (options.climbs && climb && climb.distance <= (mode === 'bike' ? 1500 : 800)) {
        const water = lastWater(route, guidance.along, climb.end);
        const text =
            `Daqui a ${shortDistance(climb.distance)} começa uma subida: ` +
            `${shortDistance(climb.end - climb.start)} a ${Math.round(climb.grade * 100)} %.` +
            (water ? ` Última água antes do alto a ${shortDistance(water.along - guidance.along)}.` : '');
        add({ key: `climb-${climb.start}`, kind: 'climb', text, speech: spoken(text) });
    }

    return alerts;
}

/** A última fonte entre aqui e o alto da subida. */
export function lastWater(route: FollowRoute, from: number, to: number): RoutePoi | null {
    const waters = route.pois.filter(
        (p) => p.category === 'agua' && p.detour <= 150 && p.along > from && p.along <= to,
    );

    return waters[waters.length - 1] ?? null;
}

/** As abreviaturas por extenso, para a voz as ler bem. */
export function spoken(text: string): string {
    return text
        .replace(/(\d) km\b/g, '$1 quilómetros')
        .replace(/(\d) m\b/g, '$1 metros')
        .replace(/ %/g, ' por cento');
}

/** Distância em linha reta, para quando não se segue nenhum trilho. */
export function aroundMe(position: LngLat, pois: Omit<RoutePoi, 'along' | 'detour'>[]): RoutePoi[] {
    return pois
        .map((poi) => ({ ...poi, along: distance(position, poi.lngLat), detour: 0 }))
        .sort((a, b) => a.along - b.along);
}
