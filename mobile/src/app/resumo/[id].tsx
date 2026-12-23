import { Redirect, useLocalSearchParams, useRouter } from 'expo-router';
import { StatusBar } from 'expo-status-bar';
import { useState } from 'react';
import { KeyboardAvoidingView, Platform, ScrollView, StyleSheet, TextInput, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { TrackShape } from '@/components/track-shape';
import { Button, Chip, ErrorText, Segmented, Text, Title } from '@/components/ui';
import { getFollow, setFollow } from '@/lib/follow';
import { duration, km, thousands } from '@/lib/format';
import { cumulative } from '@/lib/geo';
import { useSession } from '@/lib/session';
import { activities, colors, fonts } from '@/lib/theme';
import { activeSeconds } from '@/recording/accumulate';
import { recordings } from '@/recording/db';
import { reopen, useRecorder } from '@/recording/recorder';
import { discard, saveForSending, syncPending } from '@/recording/sync';

export default function Summary() {
    const { id } = useLocalSearchParams<{ id: string }>();
    const router = useRouter();
    const insets = useSafeAreaInsets();
    const { user, refresh } = useSession();
    const busyRecorder = useRecorder().activity !== null;
    const [activity] = useState(() => recordings.find(id));
    const [line] = useState(() => recordings.points(id).map((p): [number, number] => [p.lon, p.lat]));
    const [name, setName] = useState(activity?.name ?? '');
    const [type, setType] = useState(activity?.activityType ?? 'hiking');
    const [visibility, setVisibility] = useState(activity?.visibility ?? 'public');
    const [confirming, setConfirming] = useState(false);
    const [error, setError] = useState<string | null>(activity?.error ?? null);

    if (!activity || !user) {
        return <Redirect href="/eu" />;
    }

    const tooShort = line.length < 2;
    const follow = activity.following ? getFollow() : null;
    // Só se larga o trilho quando se chegou ao fim; a meio pode-se continuar amanhã.
    const arrived = follow !== null && (activity.along ?? 0) > (cumulative(follow.line).at(-1) ?? 0) * 0.95;

    const leave = () => router.dismissTo('/eu');

    const save = () => {
        saveForSending({ ...activity, name: name.trim() || activity.name, activityType: type, visibility });
        if (arrived && !busyRecorder) {
            setFollow(null);
        }
        void syncPending(user.id).then(refresh);
        leave();
    };

    const keepGoing = async () => {
        // Se o GPS não ligar fica reaberta, em pausa: o co-piloto deixa tentar outra vez.
        await reopen(activity.id).catch(() => undefined);
        router.replace('/copiloto');
    };

    return (
        <KeyboardAvoidingView style={{ flex: 1 }} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
            <StatusBar style="light" />
            <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ paddingBottom: 20 }}>
                <View style={{ backgroundColor: colors.forest, paddingTop: insets.top + 22, paddingHorizontal: 16, paddingBottom: 20, flexDirection: 'row', gap: 12 }}>
                    <View style={{ flex: 1, gap: 12 }}>
                        <Title size={28} color="#FFFFFF">Percurso gravado</Title>
                        <Text size={44} weight="display" color="#FFFFFF">{km(activity.distance)}</Text>
                        <View style={{ flexDirection: 'row', gap: 22 }}>
                            <Fact value={duration(activeSeconds(activity))} label="em andamento" />
                            <Fact value={`↑ ${thousands(Math.round(activity.gain))} m`} label="subida" />
                        </View>
                    </View>
                    {!tooShort && <TrackShape line={line} width={116} height={150} radius={16} />}
                </View>

                <View style={{ padding: 16, gap: 14 }}>
                    <ErrorText>{error}</ErrorText>
                    {tooShort ? (
                        <Text color={colors.muted} style={{ lineHeight: 22 }}>
                            Este percurso é curto demais para guardar: o GPS ainda não tinha dado posições suficientes. Podes continuar a gravar ou descartar.
                        </Text>
                    ) : (
                        <>
                            <View style={{ gap: 6 }}>
                                <Text size={13} weight="bold" color={colors.muted}>Nome</Text>
                                <TextInput accessibilityLabel="Nome" value={name} onChangeText={setName} maxLength={255} style={styles.input} />
                            </View>
                            <View style={{ gap: 6 }}>
                                <Text size={13} weight="bold" color={colors.muted}>Atividade</Text>
                                <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>
                                    {activities.map((a) => <Chip key={a.value} label={a.label} selected={type === a.value} onPress={() => setType(a.value)} />)}
                                </View>
                            </View>
                            <View style={{ gap: 6 }}>
                                <Text size={13} weight="bold" color={colors.muted}>Quem vê o trilho</Text>
                                <Segmented label="Quem vê o trilho" value={visibility} onChange={setVisibility}
                                    options={[{ value: 'public', label: 'Todos' }, { value: 'private', label: 'Só eu' }]} />
                                <Text size={13} color={colors.muted} style={{ lineHeight: 18 }}>
                                    {visibility === 'public'
                                        ? 'Aparece no feed e em Explorar, com o início e o fim à vista de todos.'
                                        : 'Só tu vês este trilho.'}
                                </Text>
                            </View>
                        </>
                    )}
                </View>
            </ScrollView>
            <View style={[styles.bottom, { paddingBottom: insets.bottom + 8 }]}>
                {confirming ? (
                    <>
                        <Text weight="semibold" style={{ textAlign: 'center' }}>Apagar este percurso de vez?</Text>
                        <View style={{ flexDirection: 'row', gap: 10 }}>
                            <Button title="Não, manter" kind="outline" style={{ flex: 1 }} onPress={() => setConfirming(false)} />
                            <Button title="Apagar" style={{ flex: 1, backgroundColor: colors.danger }} onPress={() => {
                                discard(activity.id);
                                leave();
                            }} />
                        </View>
                    </>
                ) : (
                    <>
                        {!tooShort && <Button title="Guardar" onPress={() => {
                            setError(null);
                            save();
                        }} />}
                        <View style={{ flexDirection: 'row', justifyContent: 'space-between' }}>
                            {busyRecorder ? <View /> : <Button title="Continuar a gravar" kind="plain" small onPress={() => void keepGoing()} />}
                            <Button title="Descartar" kind="danger" small onPress={() => setConfirming(true)} />
                        </View>
                    </>
                )}
            </View>
        </KeyboardAvoidingView>
    );
}

function Fact({ value, label }: { value: string; label: string }) {
    return (
        <View>
            <Text size={20} weight="display" color="#FFFFFF">{value}</Text>
            <Text size={12} color={colors.onForest}>{label}</Text>
        </View>
    );
}

const styles = StyleSheet.create({
    input: {
        borderWidth: 1, borderColor: colors.border, borderRadius: 14, backgroundColor: colors.surface, minHeight: 48,
        paddingHorizontal: 14, fontFamily: fonts.semibold, fontSize: 16, color: colors.ink,
    },
    bottom: { backgroundColor: colors.surface, borderTopWidth: 1, borderTopColor: colors.line, paddingHorizontal: 16, paddingTop: 12, gap: 6 },
});
