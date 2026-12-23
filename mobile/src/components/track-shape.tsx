import { useMemo } from 'react';
import Svg, { Path, Rect } from 'react-native-svg';

import { boundsOf } from '@/lib/geo';
import { colors } from '@/lib/theme';
import type { Coordinate } from '@/lib/types';

/** O desenho do trilho em miniatura, sobre curvas de nível. */
export function TrackShape({ line, color = colors.forest, width = 84, height = 84, radius = 12 }: {
    line: Coordinate[] | null | undefined; color?: string; width?: number; height?: number; radius?: number;
}) {
    const path = useMemo(() => shape(line ?? [], width, height), [line, width, height]);

    return (
        <Svg width={width} height={height} viewBox={`0 0 ${width} ${height}`} style={{ borderRadius: radius, overflow: 'hidden' }}>
            <Rect width={width} height={height} rx={radius} fill={colors.mapGround} />
            <Path
                d={[0.3, 0.68].map((y) => `M0 ${height * y}C${width * 0.25} ${height * (y - 0.1)} ${width * 0.5} ${height * (y + 0.1)} ${width} ${height * (y - 0.05)}`).join('')}
                stroke={colors.contour} strokeWidth={1.2} fill="none" />
            <Path d={path} stroke={color} strokeWidth={3.5} strokeLinecap="round" strokeLinejoin="round" fill="none" />
        </Svg>
    );
}

function shape(line: Coordinate[], width: number, height: number): string {
    const box = boundsOf(line);
    if (!box) {
        return '';
    }

    const stretch = Math.cos((((box[1] + box[3]) / 2) * Math.PI) / 180);
    const w = Math.max(1e-9, (box[2] - box[0]) * stretch);
    const h = Math.max(1e-9, box[3] - box[1]);
    const scale = Math.min((width - 20) / w, (height - 20) / h);
    const step = Math.max(1, Math.floor(line.length / 150));
    const kept = line.filter((_, i) => i % step === 0 || i === line.length - 1);

    return kept
        .map(([lon, lat], i) => {
            const x = width / 2 + ((lon - box[0]) * stretch - w / 2) * scale;
            const y = height / 2 - (lat - box[1] - h / 2) * scale;

            return `${i === 0 ? 'M' : 'L'}${x.toFixed(1)} ${y.toFixed(1)}`;
        })
        .join('');
}
