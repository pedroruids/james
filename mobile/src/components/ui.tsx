import { useRouter } from 'expo-router';
import type { ReactNode } from 'react';
import {
    ActivityIndicator, Pressable, StyleSheet, Text as NativeText, View,
    type PressableProps, type StyleProp, type TextProps, type TextStyle, type ViewStyle,
} from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { initial } from '@/lib/format';
import { colors, fonts } from '@/lib/theme';

import { Icon, type IconName } from './icon';

type Weight = keyof typeof fonts;

export function Text({
    size = 15, weight = 'regular', color = colors.ink, style, ...props
}: TextProps & { size?: number; weight?: Weight; color?: string }) {
    return <NativeText {...props} style={[{ fontFamily: fonts[weight], fontSize: size, color }, style]} />;
}

export function Title({ size = 28, ...props }: TextProps & { size?: number; color?: string }) {
    return <Text accessibilityRole="header" size={size} weight="display" {...props} style={[{ lineHeight: size * 1.15 }, props.style]} />;
}

/** Título de secção em maiúsculas pequenas. */
export function Label({ children, color = colors.muted, style }: { children: ReactNode; color?: string; style?: StyleProp<TextStyle> }) {
    return <Text size={12} weight="bold" color={color} style={[{ letterSpacing: 0.4, textTransform: 'uppercase' }, style]}>{children}</Text>;
}

export function Card({ children, style }: { children: ReactNode; style?: StyleProp<ViewStyle> }) {
    return <View style={[styles.card, style]}>{children}</View>;
}

/** Área de toque que escurece ao premir. */
export function Touch({ style, ...props }: Omit<PressableProps, 'style'> & { style?: StyleProp<ViewStyle> }) {
    return (
        <Pressable accessibilityRole="button" {...props}
            style={({ pressed }) => [style, pressed && { opacity: 0.7 }, props.disabled && { opacity: 0.5 }]} />
    );
}

type ButtonKind = 'primary' | 'go' | 'outline' | 'plain' | 'danger';

const BUTTONS: Record<ButtonKind, { background: string; color: string; border?: string }> = {
    primary: { background: colors.forest, color: '#FFFFFF' },
    go: { background: colors.caminho, color: colors.ink },
    outline: { background: colors.surface, color: colors.forest, border: colors.border },
    plain: { background: 'transparent', color: colors.forest },
    danger: { background: 'transparent', color: colors.danger },
};

export function Button({
    title, onPress, kind = 'primary', icon, loading = false, disabled = false, small = false, style,
}: {
    title: string; onPress: () => void; kind?: ButtonKind; icon?: IconName;
    loading?: boolean; disabled?: boolean; small?: boolean; style?: StyleProp<ViewStyle>;
}) {
    const look = BUTTONS[kind];

    return (
        <Touch onPress={onPress} disabled={disabled || loading} accessibilityState={{ busy: loading }}
            style={[
                styles.button,
                { backgroundColor: look.background, minHeight: small ? 44 : 52, borderRadius: small ? 14 : 16 },
                look.border !== undefined && { borderWidth: 1.5, borderColor: look.border },
                style,
            ]}>
            {loading ? <ActivityIndicator color={look.color} /> : (
                <>
                    {icon && <Icon name={icon} size={20} color={look.color} />}
                    <Text size={small ? 14 : 16} weight="bold" color={look.color}>{title}</Text>
                </>
            )}
        </Touch>
    );
}

export function IconButton({ icon, label, onPress, floating = false }: {
    icon: IconName; label: string; onPress: () => void; floating?: boolean;
}) {
    return (
        <Touch accessibilityLabel={label} onPress={onPress} style={[styles.iconButton, floating && styles.floating]}>
            <Icon name={icon} color={colors.forest} />
        </Touch>
    );
}

export function Avatar({ name, size = 36, mine = false }: { name: string; size?: number; mine?: boolean }) {
    return (
        <View style={{
            width: size, height: size, borderRadius: size / 2, alignItems: 'center', justifyContent: 'center',
            backgroundColor: mine ? colors.forest : '#FBE7A6',
        }}>
            <Text size={size * 0.39} weight="bold" color={mine ? '#FFFFFF' : colors.ink}>{initial(name)}</Text>
        </View>
    );
}

export function Chip({ label, selected, onPress, dot, count }: {
    label: string; selected: boolean; onPress: () => void; dot?: string; count?: number;
}) {
    const color = selected ? '#FFFFFF' : colors.ink;

    return (
        <Touch accessibilityState={{ selected }} onPress={onPress}
            style={[styles.chip, { backgroundColor: selected ? colors.forest : colors.chip }]}>
            {dot && <View style={{ width: 8, height: 8, borderRadius: 4, backgroundColor: selected ? '#FFFFFF' : dot }} />}
            <Text size={14} weight="semibold" color={color}>{label}</Text>
            {count !== undefined && <Text size={14} color={color} style={{ opacity: 0.75 }}>{count}</Text>}
        </Touch>
    );
}

/** Escolha entre poucas opções, lado a lado. `fit`: cada uma com a largura do seu texto. */
export function Segmented<T extends string>({ options, value, onChange, label, fit = false }: {
    options: { value: T; label: string }[]; value: T; onChange: (value: T) => void; label: string; fit?: boolean;
}) {
    return (
        <View accessibilityLabel={label} style={styles.segmented}>
            {options.map((option) => {
                const on = option.value === value;

                return (
                    <Touch key={option.value} accessibilityState={{ selected: on }} onPress={() => onChange(option.value)}
                        style={[styles.segment, fit && { flexBasis: 'auto' }, on && { backgroundColor: colors.forest }]}>
                        <Text size={14} weight="semibold" numberOfLines={1} color={on ? '#FFFFFF' : colors.ink}>{option.label}</Text>
                    </Touch>
                );
            })}
        </View>
    );
}

export function SwitchRow({ title, detail, value, onChange, last = false }: {
    title: string; detail?: string; value: boolean; onChange: (value: boolean) => void; last?: boolean;
}) {
    return (
        <Pressable accessibilityRole="switch" accessibilityLabel={title} accessibilityState={{ checked: value }}
            onPress={() => onChange(!value)} style={[styles.row, !last && styles.divider]}>
            <View style={{ flex: 1 }}>
                <Text weight="semibold">{title}</Text>
                {detail && <Text size={13} color={colors.muted} style={{ marginTop: 1 }}>{detail}</Text>}
            </View>
            <View style={[styles.switch, { backgroundColor: value ? colors.forest : '#8A968F' }]}>
                <View style={[styles.knob, { left: value ? 23 : 3 }]} />
            </View>
        </Pressable>
    );
}

export function LinkRow({ icon, title, detail, onPress, last = false }: {
    icon?: IconName; title: string; detail?: string; onPress: () => void; last?: boolean;
}) {
    return (
        <Touch onPress={onPress} style={[styles.row, { minHeight: 56 }, !last && styles.divider]}>
            {icon && <Icon name={icon} color={colors.forest} />}
            <View style={{ flex: 1 }}>
                <Text weight="semibold">{title}</Text>
                {detail && <Text size={13} color={colors.muted} style={{ marginTop: 1 }}>{detail}</Text>}
            </View>
            <Icon name="chevron" size={18} color={colors.muted} />
        </Touch>
    );
}

/** Barra de topo com botão de voltar, para os ecrãs fora dos separadores. */
export function TopBar({ title, right }: { title: string; right?: ReactNode }) {
    const insets = useSafeAreaInsets();

    return (
        <View style={[styles.topBar, { paddingTop: insets.top + 4 }]}>
            <BackButton />
            <Text accessibilityRole="header" size={17} weight="bold" numberOfLines={1} style={{ flex: 1, textAlign: 'center' }}>{title}</Text>
            <View style={{ minWidth: 44, alignItems: 'flex-end' }}>{right}</View>
        </View>
    );
}

export function BackButton({ floating = false }: { floating?: boolean }) {
    const router = useRouter();

    return (
        <IconButton icon="back" label="Voltar" floating={floating}
            onPress={() => (router.canGoBack() ? router.back() : router.replace('/'))} />
    );
}

/** O que aparece em vez do conteúdo: a carregar, erro (com nova tentativa) ou vazio. */
export function Notice({ loading = false, text, onRetry }: { loading?: boolean; text?: string | null; onRetry?: () => void }) {
    return (
        <View style={styles.notice}>
            {loading ? <ActivityIndicator color={colors.forest} accessibilityLabel="A carregar" /> : (
                <>
                    <Text size={14} color={colors.muted} style={{ textAlign: 'center', lineHeight: 20 }}>{text}</Text>
                    {onRetry && <Button title="Tentar outra vez" kind="outline" small onPress={onRetry} />}
                </>
            )}
        </View>
    );
}

export function ErrorText({ children }: { children: string | null }) {
    return children ? (
        <Text accessibilityRole="alert" size={14} weight="medium" color={colors.danger} style={{ lineHeight: 20 }}>{children}</Text>
    ) : null;
}

export function OfflineBanner({ visible }: { visible: boolean }) {
    return visible ? (
        <View style={styles.offline}>
            <Text size={13} weight="medium" color="#6B5A00">Sem rede. Estás a ver o que ficou guardado no telemóvel.</Text>
        </View>
    ) : null;
}

const styles = StyleSheet.create({
    card: {
        backgroundColor: colors.surface, borderRadius: 16, overflow: 'hidden',
        shadowColor: colors.ink, shadowOpacity: 0.06, shadowRadius: 3, shadowOffset: { width: 0, height: 1 }, elevation: 1,
    },
    button: { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, paddingHorizontal: 16 },
    iconButton: { width: 44, height: 44, alignItems: 'center', justifyContent: 'center' },
    floating: {
        backgroundColor: colors.surface, borderRadius: 12,
        shadowColor: '#000000', shadowOpacity: 0.15, shadowRadius: 8, shadowOffset: { width: 0, height: 2 }, elevation: 3,
    },
    chip: { flexDirection: 'row', alignItems: 'center', gap: 6, borderRadius: 12, paddingHorizontal: 12, minHeight: 40 },
    segmented: { flexDirection: 'row', backgroundColor: colors.track, borderRadius: 13, padding: 3, gap: 2 },
    segment: { flex: 1, minHeight: 44, borderRadius: 10, alignItems: 'center', justifyContent: 'center', paddingHorizontal: 4 },
    row: { flexDirection: 'row', alignItems: 'center', gap: 12, paddingHorizontal: 14, paddingVertical: 10, minHeight: 48 },
    divider: { borderBottomWidth: 1, borderBottomColor: colors.chip },
    switch: { width: 48, height: 28, borderRadius: 14 },
    knob: { position: 'absolute', top: 3, width: 22, height: 22, borderRadius: 11, backgroundColor: '#FFFFFF' },
    topBar: { flexDirection: 'row', alignItems: 'center', gap: 8, paddingHorizontal: 12, paddingBottom: 6 },
    notice: { padding: 28, gap: 14, alignItems: 'center', justifyContent: 'center' },
    offline: { backgroundColor: '#FFF4C7', borderRadius: 12, paddingHorizontal: 14, paddingVertical: 10 },
});
