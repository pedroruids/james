import { travelTime, type FollowRoute, type Mode } from './copilot';
import { pointAt } from './geo';
import type { LngLat, RainAhead } from './types';

/** Só cálculo e texto; quem pede ao james é `use-rain.ts`. */

export type RainPoint = { lat: number; lon: number; in_min: number };

const MINUTES = [0, 30, 60, 90, 120];
const STEP_M = 100;

/** Duas casas decimais (~1 km): chega para a chuva e não diz onde a pessoa está ao certo. */
const round = (value: number) => Math.round(value * 100) / 100;

/** Por onde se vai passar nas próximas duas horas; sem trilho a seguir, conta-se ficar por aqui. */
export function pointsAhead(position: LngLat, route: FollowRoute | null, along: number | null, mode: Mode): RainPoint[] {
    const here = { lat: round(position[1]), lon: round(position[0]), in_min: 0 };
    if (!route || along === null) {
        return [here];
    }

    const points = [here];
    let seconds = 0;
    let at = along;
    let elevation = pointAt(route.line, route.distances, at)[2] ?? 0;

    for (const minute of MINUTES.slice(1)) {
        while (seconds < minute * 60 && at < route.length) {
            const next = Math.min(at + STEP_M, route.length);
            const height = pointAt(route.line, route.distances, next)[2] ?? elevation;
            seconds += travelTime(next - at, Math.max(0, height - elevation), mode);
            at = next;
            elevation = height;
        }
        if (seconds < minute * 60) {
            break; // já chegou
        }

        const [lon, lat] = pointAt(route.line, route.distances, at);
        points.push({ lat: round(lat), lon: round(lon), in_min: minute });
    }

    return points;
}

/** O que dizer da chuva, ou `null` se não há nada a dizer. `age` são os minutos desde a resposta. */
export function rainText(rain: RainAhead, age = 0): { title: string; detail: string } | null {
    if (rain.starts_in_min === null) {
        return null;
    }

    const what = rain.thunder ? 'Trovoada' : rain.heavy ? 'Chuva forte' : 'Chuva';
    const starts = rain.starts_in_min - age;
    const ends = rain.ends_in_min === null ? null : rain.ends_in_min - age;
    if (ends !== null && ends <= 0) {
        return null;
    }

    const stops = ends === null ? 'Deve durar mais de duas horas.' : `Deve parar daqui a cerca de ${span(ends)}.`;

    return {
        title: starts <= 7 ? `${what} agora ou daqui a nada` : `${what} daqui a cerca de ${span(starts)}`,
        detail: rain.thunder ? 'Sai de cumes, cristas e de baixo de árvores isoladas.' : stops,
    };
}

/** De 5 em 5 minutos: mais certo do que isto é enganar. */
function span(minutes: number): string {
    const rounded = Math.max(5, Math.round(minutes / 5) * 5);
    if (rounded < 60) {
        return `${rounded} minutos`;
    }

    const rest = rounded % 60;

    return `${rounded < 120 ? '1 hora' : `${Math.floor(rounded / 60)} horas`}${rest ? ` e ${rest}` : ''}`;
}
