import { buildRoute } from '../copilot';
import { pointsAhead, rainText } from '../rain';
import type { Coordinate } from '../types';

const M = 1 / 111195;
const north = (length: number): Coordinate[] => Array.from({ length: length / 100 + 1 }, (_, i): Coordinate => [-8.6, 41 + i * 100 * M, 100]);
const dry = { known: true, starts_in_min: null, ends_in_min: null, heavy: false, thunder: false };

describe('pointsAhead', () => {
    it('diz por onde se passa, ao ritmo de quem anda', () => {
        const points = pointsAhead([-8.6, 41], buildRoute(north(20000)), 0, 'foot');

        expect(points.map((p) => p.in_min)).toEqual([0, 30, 60, 90, 120]);
        // 4,5 km numa hora, arredondado a 0,01 graus.
        expect(points[2].lat).toBeCloseTo(41.04, 5);
        expect(points[4].lat).toBeCloseTo(41.08, 5);
    });

    it('para no fim do trilho', () => {
        expect(pointsAhead([-8.6, 41], buildRoute(north(3000)), 0, 'foot').map((p) => p.in_min)).toEqual([0, 30]);
    });

    it('sem trilho manda só o sítio, arredondado', () => {
        expect(pointsAhead([-8.61234, 41.14567], null, null, 'bike')).toEqual([{ lat: 41.15, lon: -8.61, in_min: 0 }]);
    });
});

describe('rainText', () => {
    it('não diz nada sem chuva nem depois de ela passar', () => {
        expect(rainText(dry)).toBeNull();
        expect(rainText({ ...dry, starts_in_min: 0, ends_in_min: 15 }, 16)).toBeNull();
    });

    it('diz quando começa e quando para, e desconta o tempo que passou', () => {
        const rain = { ...dry, starts_in_min: 45, ends_in_min: 75 };

        expect(rainText(rain)).toEqual({ title: 'Chuva daqui a cerca de 45 minutos', detail: 'Deve parar daqui a cerca de 1 hora e 15.' });
        expect(rainText(rain, 5)?.title).toBe('Chuva daqui a cerca de 40 minutos');
        expect(rainText(rain, 40)?.title).toBe('Chuva agora ou daqui a nada');
    });

    it('a trovoada vem primeiro', () => {
        expect(rainText({ ...dry, starts_in_min: 60, heavy: true, thunder: true })?.title).toBe('Trovoada daqui a cerca de 1 hora');
    });
});
