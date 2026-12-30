import Svg, { Circle, Path } from 'react-native-svg';

/** Ícones do design, em linhas de 24 × 24. */
const ICONS = {
    home: ['M4 11 12 4l8 7v9h-5v-6H9v6H4z'],
    arrow: ['M4 9h9V5l7 7-7 7v-4H4z'],
    route: ['M4 6a2 2 0 1 0 4 0a2 2 0 1 0-4 0', 'M16 18a2 2 0 1 0 4 0a2 2 0 1 0-4 0', 'M8 6h7a3.5 3.5 0 0 1 0 7H9a3.5 3.5 0 0 0 0 7h7'],
    plus: ['M12 5v14M5 12h14'],
    check: ['m5 12.5 4.5 4.5L19 7.5'],
    camera: ['M4 8h3.5L9 5.5h6L16.5 8H20v11H4z', 'M8.5 13a3.5 3.5 0 1 0 7 0a3.5 3.5 0 1 0-7 0'],
    bed: ['M3 18V6M3 14h18v4M21 14v-2a3 3 0 0 0-3-3h-7v5', 'M5.5 10.5a1.5 1.5 0 1 0 3 0a1.5 1.5 0 1 0-3 0'],
    food: ['M7 3v7M4.5 3v4a2.5 2.5 0 0 0 5 0V3M7 10v11M17 3c-2 1-3 3.500-3 6.500 0 2 1 3 3 3zM17 3v18'],
    device: ['M7 3h10v18H7z', 'M10 18h4'],
    share: ['M12 15V4M8 8l4-4 4 4M5 13v7h14v-7'],
    download: ['M12 4v11M8 11l4 4 4-4M5 20h14'],
    more: ['M5 12h.01M12 12h.01M19 12h.01'],
    people: ['M6 8a3 3 0 1 0 6 0a3 3 0 1 0-6 0', 'M3 20c.6-3.600 2.800-5.500 6-5.500s5.400 1.900 6 5.500', 'M15.500 5.200a3 3 0 0 1 0 5.600M17.500 14.800c2 .7 3.100 2.500 3.500 5.200'],
    file: ['M6 3h8l4 4v14H6z', 'M14 3v4h4'],
    pause: ['M8 5v14M16 5v14'],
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
    rain: ['M7 15a4 4 0 0 1-.500-8A6 6 0 0 1 18 8.500a3.300 3.300 0 0 1 0 6.500', 'M9 14l-1.500 4M13 14l-1.500 4M17 17l-1 3'],
    sun: ['M8 12a4 4 0 1 0 8 0a4 4 0 1 0-8 0', 'M12 3v2M12 19v2M3 12h2M19 12h2M5.6 5.6 7 7M17 17l1.4 1.4M18.4 5.6 17 7M7 17l-1.4 1.4'],
    cloud: ['M7 18a4 4 0 0 1-.5-8A6 6 0 0 1 18 11.5a3.3 3.3 0 0 1 0 6.5z'],
    cloudSun: ['M7 20a3.6 3.6 0 0 1-.4-7.2A5.4 5.4 0 0 1 16.5 14a3 3 0 0 1 0 6z', 'M11.5 6.5a4 4 0 0 1 7 4', 'M15 3V2M19.5 5l.8-.8M21 9.5h1M10 4.5l-.8-.8'],
    fog: ['M7 13a4 4 0 0 1-.5-8A6 6 0 0 1 18 6.5a3.3 3.3 0 0 1 0 6.5z', 'M5 17h14M8 21h8'],
    storm: ['M7 14a4 4 0 0 1-.5-8A6 6 0 0 1 18 7.5a3.3 3.3 0 0 1 0 6.5', 'm12.5 11-2.5 5h4l-2.5 5'],
    snow: ['M7 15a4 4 0 0 1-.5-8A6 6 0 0 1 18 8.5a3.3 3.3 0 0 1 0 6.5z', 'M8 18.5h.01M12 18.5h.01M16 18.5h.01M10 21.5h.01M14 21.5h.01'],
    wind: ['M3 9h11a2.5 2.5 0 1 0-2.5-2.5', 'M3 13h15.5a2.5 2.5 0 1 1-2.5 2.5', 'M3 17h7a2 2 0 1 1-2 2'],
    heat: ['M10 13.5V5a2 2 0 1 1 4 0v8.5a4 4 0 1 1-4 0z'],
    cold: ['M12 3v18M4.2 7.5l15.6 9M19.8 7.5l-15.6 9'],
    fire: ['M12 21a6 6 0 0 0 6-6c0-4-3-5.5-4-9-2 1.5-2.5 3.5-2.5 5.5C10 11 9.5 10 9.5 9 7.5 10.5 6 12.5 6 15a6 6 0 0 0 6 6Z'],
    mountain: ['M3 19 10 6l4 7 2-3 5 9z'],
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
