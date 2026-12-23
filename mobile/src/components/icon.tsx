import Svg, { Circle, Path } from 'react-native-svg';

/** Ícones do design, em linhas de 24 × 24. */
const ICONS = {
    map: ['m9 4-6 2v14l6-2 6 2 6-2V4l-6 2-6-2Z', 'M9 4v14M15 6v14'],
    search: ['M4 11a7 7 0 1 0 14 0a7 7 0 1 0-14 0', 'm20 20-4-4'],
    record: ['M3 12a9 9 0 1 0 18 0a9 9 0 1 0-18 0'],
    feed: ['M5 11a8 8 0 0 1 8 8M5 5a14 14 0 0 1 14 14'],
    me: ['M8 8a4 4 0 1 0 8 0a4 4 0 1 0-8 0', 'M4 21c1-4 4-6 8-6s7 2 8 6'],
    back: ['m15 5-7 7 7 7'],
    chevron: ['m9 5 7 7-7 7'],
    close: ['M6 6l12 12M18 6 6 18'],
    target: ['M8 12a4 4 0 1 0 8 0a4 4 0 1 0-8 0', 'M12 2v3M12 19v3M2 12h3M19 12h3'],
    bell: ['M6 16V11a6 6 0 0 1 12 0v5l2 2H4l2-2Z', 'M10 21h4'],
    comment: ['M4 5h16v11H9l-5 4V5Z'],
    pin: ['M12 21s7-6 7-11.5a7 7 0 0 0-14 0C5 15 12 21 12 21Z', 'M9.5 9.5a2.5 2.5 0 1 0 5 0a2.5 2.5 0 1 0-5 0'],
    settings: ['M4 7h9M17 7h3M4 17h3M11 17h9', 'M13 7a2 2 0 1 0 4 0a2 2 0 1 0-4 0', 'M7 17a2 2 0 1 0 4 0a2 2 0 1 0-4 0'],
    link: ['M10 14a4 4 0 0 0 6 0l3-3a4 4 0 0 0-6-6l-1 1M14 10a4 4 0 0 0-6 0l-3 3a4 4 0 0 0 6 6l1-1'],
    globe: ['M3 12a9 9 0 1 0 18 0a9 9 0 1 0-18 0', 'M3 12h18M12 3c3 3 3 15 0 18M12 3c-3 3-3 15 0 18'],
    lock: ['M6 11h12v9H6z', 'M8 11V8a4 4 0 0 1 8 0v3'],
    upload: ['M12 16V5M8 9l4-4 4 4M5 20h14'],
    voice: ['M4 9.5v5h4l5 4v-13l-5 4H4Z', 'M16 9a4 4 0 0 1 0 6M19 6a8 8 0 0 1 0 12'],
    mute: ['M4 9.5v5h4l5 4v-13l-5 4H4Z', 'm17 9 5 6M22 9l-5 6'],
    left: ['M18 20v-8a4 4 0 0 0-4-4H5', 'm10 3-5 5 5 5'],
    right: ['M6 20v-8a4 4 0 0 1 4-4h9', 'm14 3 5 5-5 5'],
    straight: ['M12 21V4', 'm6 10 6-6 6 6'],
    flag: ['M6 21V4h12l-3 4 3 4H6'],
    warning: ['M12 4 2.5 20h19L12 4Z', 'M12 10v4M12 17v.5'],
    send: ['M4 12 20 5l-5 15-4-6-7-2Z'],
    sort: ['M8 5v14M5 16l3 3 3-3M16 19V5M13 8l3-3 3 3'],
} as const;

export type IconName = keyof typeof ICONS;

export function Icon({
    name, size = 22, color = '#17211B', strokeWidth = 2,
}: { name: IconName; size?: number; color?: string; strokeWidth?: number }) {
    return (
        <Svg width={size} height={size} viewBox="0 0 24 24" fill="none" stroke={color} strokeWidth={strokeWidth}
            strokeLinecap="round" strokeLinejoin="round">
            {ICONS[name].map((d) => <Path key={d} d={d} />)}
            {name === 'record' && <Circle cx={12} cy={12} r={4} fill={color} />}
            {name === 'feed' && <Circle cx={6} cy={18} r={1.4} fill={color} />}
        </Svg>
    );
}

/** O carimbo, o "gosto" do james. */
export function SealIcon({ size = 24, color, filled }: { size?: number; color: string; filled: boolean }) {
    return (
        <Svg width={size} height={size} viewBox="0 0 24 24" fill="none" stroke={color} strokeWidth={1.6}
            strokeLinecap="round" strokeLinejoin="round" style={{ transform: [{ rotate: filled ? '-9deg' : '0deg' }] }}>
            <Circle cx={12} cy={12} r={10} fill={color} fillOpacity={filled ? 0.14 : 0} />
            <Circle cx={12} cy={12} r={7.4} strokeDasharray="1.6 1.9" />
            <Path d="M7.2 15.2 10.4 9.8l2.1 3.1 1.5-1.9 2.8 4.2Z" fill={filled ? color : 'none'} />
        </Svg>
    );
}
