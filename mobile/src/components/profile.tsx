import { useMemo, useState } from 'react';
import { View } from 'react-native';
import Svg, { Line, Path } from 'react-native-svg';

import { cumulative, pointAt } from '@/lib/geo';
import { colors } from '@/lib/theme';
import type { Coordinate } from '@/lib/types';

/** Perfil de altimetria. `along` (metros) marca onde vamos. */
export function ElevationProfile({ line, height = 90, along = null, dark = false }: {
    line: Coordinate[]; height?: number; along?: number | null; dark?: boolean;
}) {
    const [width, setWidth] = useState(0);
    const shape = useMemo(() => {
        const distances = cumulative(line);
        const total = distances[distances.length - 1] ?? 0;
        if (width === 0 || total === 0) {
            return null;
        }

        const samples = Math.min(160, Math.round(width / 2));
        const values = Array.from({ length: samples + 1 }, (_, i) => pointAt(line, distances, (total * i) / samples)[2] ?? 0);
        const low = Math.min(...values);
        // Um trilho quase plano não deve parecer uma serra.
        const range = Math.max(60, Math.max(...values) - low);
        const y = (v: number) => height - 6 - ((v - low) / range) * (height - 14);
        const top = values.map((v, i) => `${i === 0 ? 'M' : 'L'}${((width * i) / samples).toFixed(1)} ${y(v).toFixed(1)}`).join('');

        return { total, top, area: `${top}L${width} ${height}L0 ${height}Z` };
    }, [line, width, height]);

    const x = shape && along !== null ? Math.min(1, along / shape.total) * width : null;
    const stroke = dark ? colors.caminho : colors.forest;

    return (
        <View accessibilityRole="image" accessibilityLabel="Perfil de altimetria" style={{ height }}
            onLayout={(e) => setWidth(e.nativeEvent.layout.width)}>
            {shape && (
                <Svg width={width} height={height}>
                    <Path d={shape.area} fill={stroke} fillOpacity={dark ? 0.22 : 0.14} />
                    <Path d={shape.top} stroke={stroke} strokeWidth={2.2} fill="none" strokeLinejoin="round" />
                    {x !== null && <Line x1={x} x2={x} y1={0} y2={height} stroke={dark ? '#FFFFFF' : colors.ink} strokeWidth={1.5} strokeDasharray="3 3" />}
                </Svg>
            )}
        </View>
    );
}
