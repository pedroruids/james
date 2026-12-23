import { useEffect, useMemo, useState } from 'react';
import type { PointerEvent } from 'react';
import { publishHoverPoint } from '@/lib/map-hover';
import { cn } from '@/lib/utils';
import type { LineStringGeometry } from '@/types';

const WIDTH = 800;
const HEIGHT = 160;
const PADDING = 4;

/**
 * Perfil de altimetria simples (distância × altitude), em SVG.
 * Ao passar o rato (ou o dedo) mostra a distância e a altitude nesse ponto
 * e um pino no mapa da página (`attachHoverMarker`).
 */
export function ElevationProfile({
    geometry,
    chartClassName,
}: {
    geometry: LineStringGeometry;
    /** Classes do gráfico (ex.: outra altura; por omissão h-40). */
    chartClassName?: string;
}) {
    const profile = useMemo(() => buildProfile(geometry), [geometry]);
    const [hover, setHover] = useState<HoverSample | null>(null);

    // Ao sair da página (ou trocar de trilho) tira o pino do mapa.
    useEffect(() => () => publishHoverPoint(null), [geometry]);

    if (!profile) {
        return (
            <p className="text-sm text-muted-foreground">
                Este trilho não tem dados de altitude.
            </p>
        );
    }

    const { points, maxDistance, minEle, maxEle } = profile;
    const range = Math.max(maxEle - minEle, 10);
    const x = (d: number) =>
        PADDING + (d / maxDistance) * (WIDTH - PADDING * 2);
    const y = (e: number) =>
        HEIGHT - PADDING - ((e - minEle) / range) * (HEIGHT - PADDING * 2);

    const line = points
        .map(
            ([d, e], i) =>
                `${i ? 'L' : 'M'}${x(d).toFixed(1)},${y(e).toFixed(1)}`,
        )
        .join(' ');
    const area = `${line} L${x(maxDistance)},${HEIGHT} L${x(0)},${HEIGHT} Z`;

    const onPointerMove = (event: PointerEvent<HTMLDivElement>) => {
        const rect = event.currentTarget.getBoundingClientRect();
        const ratio = Math.min(
            1,
            Math.max(0, (event.clientX - rect.left) / rect.width),
        );
        const sample = sampleAt(profile, ratio * maxDistance);
        setHover(sample);
        publishHoverPoint(sample.point);
    };
    const onPointerLeave = () => {
        setHover(null);
        publishHoverPoint(null);
    };

    return (
        <figure className="space-y-1">
            <div
                className={cn(
                    'relative h-40 w-full cursor-crosshair touch-pan-y',
                    chartClassName,
                )}
                onPointerMove={onPointerMove}
                onPointerDown={onPointerMove}
                onPointerLeave={onPointerLeave}
                onPointerCancel={onPointerLeave}
            >
                <svg
                    viewBox={`0 0 ${WIDTH} ${HEIGHT}`}
                    className="h-full w-full"
                    preserveAspectRatio="none"
                    role="img"
                    aria-label="Perfil de altimetria"
                >
                    <path d={area} className="fill-orange-500/20" />
                    <path
                        d={line}
                        className="fill-none stroke-orange-600"
                        strokeWidth={2}
                        vectorEffect="non-scaling-stroke"
                    />
                </svg>
                {hover && (
                    <HoverGuide
                        left={(x(hover.distance) / WIDTH) * 100}
                        top={(y(hover.elevation) / HEIGHT) * 100}
                        sample={hover}
                    />
                )}
            </div>
            <figcaption className="flex justify-between text-xs text-muted-foreground">
                <span>0 km</span>
                <span>
                    mín. {Math.round(minEle)} m · máx. {Math.round(maxEle)} m
                </span>
                <span>
                    {(maxDistance / 1000).toLocaleString('pt-PT', {
                        maximumFractionDigits: 1,
                    })}{' '}
                    km
                </span>
            </figcaption>
        </figure>
    );
}

type HoverSample = {
    distance: number;
    elevation: number;
    point: [number, number];
};

function HoverGuide({
    left,
    top,
    sample,
}: {
    left: number;
    top: number;
    sample: HoverSample;
}) {
    return (
        <div className="pointer-events-none absolute inset-0">
            <div
                className="absolute inset-y-0 w-px bg-forest/60"
                style={{ left: `${left}%` }}
            />
            <div
                className="absolute size-3 -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-white bg-forest shadow"
                style={{ left: `${left}%`, top: `${top}%` }}
            />
            <div
                className="absolute top-0 rounded-md bg-forest px-2 py-0.5 text-xs font-medium whitespace-nowrap text-white tabular-nums shadow"
                style={{
                    left: `${left}%`,
                    transform: `translateX(${left > 80 ? '-100%' : left < 20 ? '0' : '-50%'})`,
                }}
            >
                {(sample.distance / 1000).toLocaleString('pt-PT', {
                    minimumFractionDigits: 1,
                    maximumFractionDigits: 1,
                })}{' '}
                km · {Math.round(sample.elevation)} m
            </div>
        </div>
    );
}

type Profile = NonNullable<ReturnType<typeof buildProfile>>;

/** Distância, altitude e posição no mapa a `distance` metros do início. */
function sampleAt(profile: Profile, distance: number): HoverSample {
    const { points, coords } = profile;
    let lo = 0;
    let hi = points.length - 1;

    // Primeiro ponto com distância >= `distance` (pesquisa binária).
    while (lo < hi) {
        const mid = (lo + hi) >> 1;

        if (points[mid][0] < distance) {
            lo = mid + 1;
        } else {
            hi = mid;
        }
    }

    const i = Math.max(1, lo);
    const [d0, e0] = points[i - 1];
    const [d1, e1] = points[i];
    const t =
        d1 > d0 ? Math.min(1, Math.max(0, (distance - d0) / (d1 - d0))) : 0;
    const a = coords[i - 1];
    const b = coords[i];

    return {
        distance,
        elevation: e0 + (e1 - e0) * t,
        point: [a[0] + (b[0] - a[0]) * t, a[1] + (b[1] - a[1]) * t],
    };
}

function buildProfile(geometry: LineStringGeometry) {
    const coords = geometry.coordinates;

    if (coords.length < 2 || coords.every((c) => !c[2])) {
        return null;
    }

    let distance = 0;
    const points: [number, number][] = [[0, coords[0][2] ?? 0]];

    for (let i = 1; i < coords.length; i++) {
        distance += haversine(coords[i - 1], coords[i]);
        points.push([distance, coords[i][2] ?? 0]);
    }

    const elevations = points.map((p) => p[1]);

    return {
        points,
        coords,
        maxDistance: distance || 1,
        minEle: Math.min(...elevations),
        maxEle: Math.max(...elevations),
    };
}

function haversine(a: number[], b: number[]): number {
    const rad = Math.PI / 180;
    const dLat = (b[1] - a[1]) * rad;
    const dLon = (b[0] - a[0]) * rad;
    const h =
        Math.sin(dLat / 2) ** 2 +
        Math.cos(a[1] * rad) * Math.cos(b[1] * rad) * Math.sin(dLon / 2) ** 2;

    return 2 * 6371008.8 * Math.asin(Math.min(1, Math.sqrt(h)));
}
