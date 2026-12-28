import { View } from 'react-native';

import { colors } from '@/lib/theme';

import { Text } from './ui';

/** Dois ou três números lado a lado: o número grande e o que é por baixo. */
export function Facts({ items, size = 22 }: { items: { value: string; label: string }[]; size?: number }) {
    return (
        <View style={{ flexDirection: 'row', gap: 10 }}>
            {items.map(({ value, label }) => (
                <View key={label} style={{ flex: 1, gap: 1 }}>
                    <Text size={size} weight="display" numberOfLines={1} adjustsFontSizeToFit>{value}</Text>
                    <Text size={13} color={colors.muted}>{label}</Text>
                </View>
            ))}
        </View>
    );
}
