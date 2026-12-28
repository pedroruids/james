import { ago, clock, duration, km, moment, shortDistance, thousands } from '../format';
import { buildGpx } from '../gpx';
import { boundsOf, distance, elevationGain, growBounds } from '../geo';

it('escreve distâncias e tempos à portuguesa', () => {
    expect(km(18430)).toBe('18,4 km');
    expect(shortDistance(347)).toBe('350 m');
    expect(shortDistance(996)).toBe('1,0 km');
    expect(thousands(1528)).toBe('1 528');
    expect(duration(45 * 60)).toBe('45 min');
    expect(duration(4 * 3600 + 52 * 60)).toBe('4 h 52');
    expect(clock(725)).toBe('12:05');
    expect(clock(6729)).toBe('1:52:09');
});

it('diz há quanto tempo foi', () => {
    const now = new Date(2026, 11, 23, 15, 0);
    const before = (minutes: number) => new Date(now.getTime() - minutes * 60000).toISOString();

    expect(ago(before(0), now)).toBe('agora');
    expect(ago(before(5), now)).toBe('há 5 min');
    expect(ago(before(125), now)).toBe('há 2 h');
    expect(ago(before(16 * 60), now)).toBe('ontem');
    expect(ago(new Date(2026, 11, 14, 9).toISOString(), now)).toBe('14 dez');
    expect(ago(new Date(2025, 4, 2, 9).toISOString(), now)).toBe('2 mai 2025');
    expect(moment(new Date(2026, 11, 28, 8, 5).toISOString())).toBe('28 dez às 08:05');
});

it('escreve um GPX com um troço por pausa e o nome escapado', () => {
    const time = Date.UTC(2026, 11, 23, 10);
    const gpx = buildGpx('Serra & "mar"', [
        { segment: 0, lat: 41.1, lon: -8.6, elevation: 100, time },
        { segment: 0, lat: 41.2, lon: -8.6, elevation: null, time: time + 1000 },
        { segment: 2, lat: 41.3, lon: -8.6, elevation: 102.25, time: time + 9000 },
    ]);

    expect(gpx.match(/<trkseg>/g)).toHaveLength(2);
    expect(gpx.match(/<\/trkseg>/g)).toHaveLength(2);
    expect(gpx).toContain('<name>Serra &amp; &quot;mar&quot;</name>');
    expect(gpx).toContain('<trkpt lat="41.1000000" lon="-8.6000000"><ele>100.0</ele><time>2026-12-23T10:00:00.000Z</time>');
    expect(gpx).toContain('lon="-8.6000000"><time>');
});

it('mede distâncias, caixas e desnível', () => {
    expect(distance([-8.61, 41.15], [-8.54, 42.88])).toBeCloseTo(192450, -3);
    expect(boundsOf([[1, 5], [3, 2]])).toEqual([1, 2, 3, 5]);
    expect(boundsOf([])).toBeNull();
    expect(growBounds([0, 0, 0, 0], 111320)[3]).toBeCloseTo(1);
    expect(elevationGain([100, 101, 100, 102, 110, 105], 3)).toEqual({ gain: 10, loss: 5 });
});
