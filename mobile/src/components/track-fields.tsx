import { StyleSheet, TextInput, View } from 'react-native';

import { activities, colors, fonts } from '@/lib/theme';

import { Chip, Segmented, Text } from './ui';

export type TrackInfo = { name: string; activityType: string; visibility: 'public' | 'private' };

/** Nome, atividade e quem vê: o que se pergunta de um trilho solto. */
export function TrackFields({ value, onChange }: { value: TrackInfo; onChange: (value: TrackInfo) => void }) {
    return (
        <View style={{ gap: 14 }}>
            <View style={{ gap: 6 }}>
                <Text size={13} weight="bold" color={colors.muted}>Nome</Text>
                <TextInput accessibilityLabel="Nome" value={value.name} onChangeText={(name) => onChange({ ...value, name })} maxLength={255} style={styles.input} />
            </View>
            <View style={{ gap: 6 }}>
                <Text size={13} weight="bold" color={colors.muted}>Atividade</Text>
                <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>
                    {activities.map((a) => (
                        <Chip key={a.value} label={a.label} selected={value.activityType === a.value} onPress={() => onChange({ ...value, activityType: a.value })} />
                    ))}
                </View>
            </View>
            <WhoSees value={value.visibility} onChange={(visibility) => onChange({ ...value, visibility })} />
        </View>
    );
}

export function WhoSees({ value, onChange }: { value: 'public' | 'private'; onChange: (value: 'public' | 'private') => void }) {
    return (
        <View style={{ gap: 6 }}>
            <Text size={13} weight="bold" color={colors.muted}>Quem vê</Text>
            <Segmented label="Quem vê o trilho" value={value} onChange={onChange}
                options={[{ value: 'private', label: 'Só eu' }, { value: 'public', label: 'Todos' }]} />
            <Text size={13} color={colors.muted} style={{ lineHeight: 18 }}>
                {value === 'public' ? 'Aparece no feed e em Explorar, com o início e o fim à vista de todos.' : 'Só tu vês este trilho.'}
            </Text>
        </View>
    );
}

const styles = StyleSheet.create({
    input: {
        borderWidth: 1, borderColor: colors.border, borderRadius: 14, backgroundColor: colors.surface, minHeight: 48,
        paddingHorizontal: 14, fontFamily: fonts.semibold, fontSize: 16, color: colors.ink,
    },
});
