import * as Haptics from 'expo-haptics';
import { useState } from 'react';

import { api } from '@/lib/api';
import { colors } from '@/lib/theme';
import type { Seals } from '@/lib/types';

import { SealIcon } from './icon';
import { Text, Touch } from './ui';

/** Carimbar (ou tirar o carimbo). `path` é o recurso na API, por exemplo `entries/12`. */
export function SealButton({ path, seals, canSeal, onChange, size = 24 }: {
    path: string; seals: Seals; canSeal: boolean; onChange: (seals: Seals) => void; size?: number;
}) {
    const [busy, setBusy] = useState(false);
    const color = seals.mine ? colors.variant : colors.muted;

    const toggle = async () => {
        const before = seals;
        setBusy(true);
        onChange({ ...before, mine: !before.mine, count: before.count + (before.mine ? -1 : 1) });
        void Haptics.impactAsync(Haptics.ImpactFeedbackStyle.Medium).catch(() => undefined);
        try {
            onChange((await api<{ data: Seals }>(`${path}/seal`, { method: 'POST' })).data);
        } catch {
            onChange(before);
        }
        setBusy(false);
    };

    return (
        <Touch disabled={busy || !canSeal} onPress={() => void toggle()}
            accessibilityLabel={canSeal ? (seals.mine ? 'Tirar o carimbo' : 'Carimbar') : `${seals.count} carimbos`}
            accessibilityState={{ selected: seals.mine }}
            style={{ minHeight: 44, minWidth: 44, flexDirection: 'row', alignItems: 'center', gap: 6, opacity: 1 }}>
            <SealIcon size={size} color={color} filled={seals.mine} />
            <Text size={14} weight="bold" color={color}>{seals.count}</Text>
        </Touch>
    );
}
