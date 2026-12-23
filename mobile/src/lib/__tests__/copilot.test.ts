import { alertsFor, buildRoute, guide, lastWater, spoken, turnText } from '../copilot';
import type { Coordinate, LngLat } from '../types';

const M = 1 / 111195; // graus de latitude por metro

/** Linha para norte com um ponto a cada 50 m; `elevation` dá a altitude em metros. */
function north(length: number, elevation: (d: number) => number = () => 100): Coordinate[] {
    const line: Coordinate[] = [];
    for (let d = 0; d <= length; d += 50) {
        line.push([-8.6, 41 + d * M, elevation(d)]);
    }

    return line;
}

const poi = (id: number, category: string, lngLat: LngLat) => ({
    id, name: `Sítio ${id}`, category, categoryName: category, group: 'comer', stamps: false, lngLat,
});

/** Plano até 2 km, sobe 100 m até aos 3,5 km e desce. */
const hill = (d: number) => (d < 2000 ? 100 : d < 3500 ? 100 + (d - 2000) / 15 : 200 - (d - 3500) / 15);

describe('buildRoute', () => {
    it('encontra a subida e mais nenhuma', () => {
        const { climbs } = buildRoute(north(5000, hill));

        expect(climbs).toHaveLength(1);
        expect(climbs[0].start).toBeGreaterThan(1700);
        expect(climbs[0].start).toBeLessThan(2200);
        expect(climbs[0].end).toBeCloseTo(3500, -2);
        expect(climbs[0].grade).toBeCloseTo(0.066, 1);
    });

    it('não faz subidas de ondulações pequenas nem de trilhos sem altitude', () => {
        expect(buildRoute(north(5000, (d) => 100 + 8 * Math.sin(d / 200))).climbs).toEqual([]);
        expect(buildRoute(north(1000).map(([x, y]): Coordinate => [x, y])).climbs).toEqual([]);
    });

    it('separa duas subidas com uma descida no meio', () => {
        const twice = (d: number) => (d < 1000 ? d / 10 : d < 1500 ? 100 - (d - 1000) / 10 : 50 + (d - 1500) / 10);

        expect(buildRoute(north(2500, twice)).climbs).toHaveLength(2);
    });

    it('vê a viragem à direita no canto', () => {
        const up = north(500);
        const corner = up[up.length - 1];
        const lonM = M / Math.cos((corner[1] * Math.PI) / 180);
        const line = [...up, ...[1, 2, 3, 4, 5, 6].map((i): Coordinate => [corner[0] + i * 50 * lonM, corner[1], 100])];
        const { turns } = buildRoute(line);

        expect(turns).toHaveLength(1);
        expect(turns[0].at).toBeCloseTo(500, -1);
        expect(turns[0].angle).toBeGreaterThan(80);
        expect(turnText(turns[0].angle)).toBe('Vira à direita');
    });

    it('ordena os sítios pelo caminho e deixa de fora os longe', () => {
        const route = buildRoute(north(5000), [
            poi(1, 'cafe', [-8.6, 41 + 3000 * M]),
            poi(2, 'agua', [-8.601, 41 + 1000 * M]),
            poi(3, 'cafe', [-8.5, 41 + 1000 * M]),
        ]);

        expect(route.pois.map((p) => p.id)).toEqual([2, 1]);
        expect(route.pois[0].along).toBeCloseTo(1000, -1);
        expect(route.pois[0].detour).toBeCloseTo(84, -1);
    });
});

describe('guide', () => {
    it('diz quanto falta, a subida e o próximo sítio', () => {
        const route = buildRoute(north(5000, hill), [poi(1, 'agua', [-8.6, 41 + 2500 * M])]);
        const g = guide(route, [-8.6, 41 + 1500 * M], null, 'foot')!;

        expect(g.along).toBeCloseTo(1500, -1);
        expect(g.remaining).toBeCloseTo(3500, -1);
        expect(g.climbLeft).toBeGreaterThan(90);
        expect(g.nextPoi?.id).toBe(1);
        expect(g.nextPoi?.distance).toBeCloseTo(1000, -1);
        expect(g.offRoute).toBe(false);
        expect(g.finished).toBe(false);
    });

    it('num trilho de ida e volta não salta para a outra passagem', () => {
        const out = north(2000);
        const route = buildRoute([...out, ...[...out].reverse().slice(1)]);

        expect(guide(route, [-8.6, 41 + 1000 * M], 950, 'foot')!.along).toBeCloseTo(1000, -1);
        expect(guide(route, [-8.6, 41 + 1000 * M], 2950, 'foot')!.along).toBeCloseTo(3000, -1);
        // No arranque de um circular, estar em cima do fim não é ter chegado.
        expect(guide(route, [-8.6, 41], 0, 'foot')!.finished).toBe(false);
        expect(guide(route, [-8.6, 41], 3980, 'foot')!.finished).toBe(true);
    });
});

describe('alertsFor', () => {
    const route = buildRoute(north(5000, hill), [
        poi(1, 'agua', [-8.6, 41 + 1600 * M]),
        poi(2, 'agua', [-8.6, 41 + 2600 * M]),
        poi(3, 'agua', [-8.6, 41 + 4500 * M]),
    ]);
    const at = (d: number, given: Set<string>, climbs = true) =>
        alertsFor(route, guide(route, [-8.6, 41 + d * M], d - 10, 'foot')!, given, 'foot', { climbs });

    it('avisa da subida uma só vez, com a última água antes do alto', () => {
        const given = new Set<string>();
        expect(at(500, given)).toEqual([]);

        const [alert] = at(1500, given);
        expect(alert.kind).toBe('climb');
        expect(alert.text).toContain('Última água antes do alto a 1,1 km');
        expect(alert.speech).toContain('quilómetros');
        expect(at(1520, given)).toEqual([]);
        expect(lastWater(route, 1500, 3500)?.id).toBe(2);
    });

    it('respeita quem não quer avisos de subidas', () => {
        expect(at(1500, new Set(), false)).toEqual([]);
    });

    it('avisa ao sair do trilho, ao voltar e outra vez se voltar a sair', () => {
        const given = new Set<string>();
        const off = () => alertsFor(route, guide(route, [-8.598, 41 + 500 * M], 490, 'foot')!, given, 'foot', { climbs: true });

        expect(off().map((a) => a.kind)).toEqual(['off']);
        expect(off()).toEqual([]);
        expect(at(500, given).map((a) => a.kind)).toEqual(['back']);
        expect(off().map((a) => a.kind)).toEqual(['off']);
    });
});

it('lê as unidades por extenso', () => {
    expect(spoken('Daqui a 350 m: 1,2 km a 9 %')).toBe('Daqui a 350 metros: 1,2 quilómetros a 9 por cento');
});
