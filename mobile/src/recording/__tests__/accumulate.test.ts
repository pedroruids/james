import { accumulate, activeSeconds, pauseAt, type Fix } from '../accumulate';
import type { Activity } from '../types';

const T0 = Date.UTC(2026, 11, 23, 10);
const M = 1 / 111195;

const activity: Activity = {
    id: 'a', userId: 1, status: 'recording', name: 'Volta', activityType: 'hiking', visibility: 'public', mode: 'foot',
    startedAt: T0, activeMs: 0, resumedAt: T0, segment: 0, points: 0, distance: 0, gain: 0, elevationRef: null,
    last: null, following: false, along: null, error: null,
};

const fix = (seconds: number, meters: number, extra: Partial<Fix> = {}): Fix => ({
    lat: 41 + meters * M, lon: -8.6, elevation: 100, accuracy: 5, time: T0 + seconds * 1000, ...extra,
});

it('soma a distância e a subida, sem o ruído da altitude', () => {
    const elevations = [100, 102, 99, 106, 104, 112];
    const result = accumulate(activity, elevations.map((elevation, i) => fix(i * 10, i * 15, { elevation })));

    expect(result.activity.distance).toBeCloseTo(75, 0);
    expect(result.activity.gain).toBe(12);
    expect(result.points).toHaveLength(6);
    expect(activity.distance).toBe(0);
});

it('deita fora posições imprecisas, paradas, repetidas e saltos', () => {
    const { activity: next, points } = accumulate(activity, [
        fix(-60, 0), // em cache, de antes de começar
        fix(0, 0),
        fix(5, 100, { accuracy: 80 }),
        fix(6, 2), // parado
        fix(6, 5000), // salto
        fix(0, 50), // fora de ordem
        fix(20, 20),
    ]);

    expect(points).toHaveLength(2);
    expect(next.distance).toBeCloseTo(20, 0);
});

it('a pausa para o relógio, abre um troço novo e não conta a deslocação', () => {
    const before = accumulate(activity, [fix(0, 0), fix(60, 80)]).activity;
    const paused = pauseAt(before, T0 + 60_000);

    expect(activeSeconds(paused, T0 + 3_600_000)).toBe(60);
    expect(accumulate(paused, [fix(70, 90)]).points).toEqual([]);

    const resumed: Activity = { ...paused, status: 'recording', resumedAt: T0 + 600_000 };
    const after = accumulate(resumed, [fix(601, 2000), fix(660, 2050)]);

    expect(after.activity.distance).toBeCloseTo(130, 0);
    expect(after.points.map((p) => p.segment)).toEqual([1, 1]);
    expect(activeSeconds(after.activity, T0 + 660_000)).toBe(120);
});

it('com a pausa automática, o tempo parado não conta como tempo a andar', () => {
    const fixes = [fix(0, 0), fix(60, 80), fix(660, 90), fix(720, 170)];
    const auto = accumulate(activity, fixes, true).activity;
    const manual = accumulate(activity, fixes).activity;

    expect(activeSeconds(auto, T0 + 720_000, true)).toBe(120);
    expect(activeSeconds(manual, T0 + 720_000)).toBe(720);
    // Ainda parado: o relógio não anda enquanto não houver outra posição.
    expect(activeSeconds(auto, T0 + 1020_000, true)).toBe(120);
});
