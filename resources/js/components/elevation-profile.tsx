import { useMemo } from 'react';
import type { LineStringGeometry } from '@/types';

const WIDTH = 800;
const HEIGHT = 160;
const PADDING = 4;

/**
 * Perfil de altimetria simples (distância × altitude), em SVG.
 */
export function ElevationProfile({
    geometry,
}: {
    geometry: LineStringGeometry;
}) {
    const profile = useMemo(() => buildProfile(geometry), [geometry]);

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

    return (
        <figure className="space-y-1">
            <svg
                viewBox={`0 0 ${WIDTH} ${HEIGHT}`}
                className="h-40 w-full"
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
