import type { LineStringGeometry } from '@/types';

type Props = {
    geometry: LineStringGeometry;
    className?: string;
};

/**
 * Desenho do trilho em SVG, sem mapa por baixo (cartões do feed). Projeção
 * simples: longitude encolhida pelo cosseno da latitude média.
 */
export function TrackShape({ geometry, className }: Props) {
    const coords = geometry.coordinates;

    if (coords.length < 2) {
        return null;
    }

    const lats = coords.map((c) => c[1]);
    const midLat = (Math.min(...lats) + Math.max(...lats)) / 2;
    const k = Math.cos((midLat * Math.PI) / 180);
    const points = coords.map(([lon, lat]) => [lon * k, -lat]);

    const xs = points.map((p) => p[0]);
    const ys = points.map((p) => p[1]);
    const minX = Math.min(...xs);
    const minY = Math.min(...ys);
    const span = Math.max(Math.max(...xs) - minX, Math.max(...ys) - minY) || 1;
    const size = 100;
    const pad = 6;
    const scale = (size - pad * 2) / span;
    // Centra o desenho no quadrado.
    const offX = (size - (Math.max(...xs) - minX) * scale) / 2;
    const offY = (size - (Math.max(...ys) - minY) * scale) / 2;

    const scaled = points.map(([x, y]) => [
        (x - minX) * scale + offX,
        (y - minY) * scale + offY,
    ]);
    const path = scaled
        .map(
            ([x, y], i) =>
                `${i === 0 ? 'M' : 'L'}${x.toFixed(1)} ${y.toFixed(1)}`,
        )
        .join(' ');
    const [sx, sy] = scaled[0];
    const [ex, ey] = scaled[scaled.length - 1];

    return (
        <svg
            viewBox={`0 0 ${size} ${size}`}
            className={className}
            role="img"
            aria-label="Desenho do trilho"
        >
            <path
                d={path}
                fill="none"
                stroke="#1e4634"
                strokeWidth={2.5}
                strokeLinejoin="round"
                strokeLinecap="round"
            />
            <circle cx={sx} cy={sy} r={3.5} fill="#f2b705" stroke="#1e4634" />
            <circle cx={ex} cy={ey} r={3.5} fill="#b4501c" />
        </svg>
    );
}
