import { Redirect, useLocalSearchParams, useRouter } from 'expo-router';
import { StatusBar } from 'expo-status-bar';
import { useState } from 'react';
import { KeyboardAvoidingView, Platform, ScrollView, StyleSheet, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { DayPicker, dayTitle, type DayOption } from '@/components/day-picker';
import { DaySaved, DayStory } from '@/components/day-story';
import { isReady } from '@/components/entry-fields';
import { TrackFields, type TrackInfo } from '@/components/track-fields';
import { TrackShape } from '@/components/track-shape';
import { Button, ErrorText, Text, Title } from '@/components/ui';
import { EMPTY_DRAFT, type Draft } from '@/lib/draft';
import { getFollow, setFollow } from '@/lib/follow';
import { duration, km, thousands } from '@/lib/format';
import { cumulative } from '@/lib/geo';
import { useSession } from '@/lib/session';
import { useSettings } from '@/lib/settings';
import { colors } from '@/lib/theme';
import { useNextRoute } from '@/lib/use-next-route';
import { activeSeconds } from '@/recording/accumulate';
import { recordings } from '@/recording/db';
import { queueEntry } from '@/recording/outbox';
import { reopen, useRecorder } from '@/recording/recorder';
import { discard, isMine, saveForSending, syncPending, useUnsent } from '@/recording/sync';
import type { RouteDay } from '@/recording/types';

/** Cheguei: o que se fez e onde fica. */
export default function Arrived() {
    const { id } = useLocalSearchParams<{ id: string }>();
    const router = useRouter();
    const insets = useSafeAreaInsets();
    const { user, refresh } = useSession();
    const { autoPause } = useSettings();
    const busyRecorder = useRecorder().activity !== null;
    const unsent = useUnsent();
    const next = useNextRoute().data?.data ?? null;
    const [activity] = useState(() => recordings.find(id));
    const [line] = useState(() => recordings.points(id).map((p): [number, number] => [p.lon, p.lat]));
    const [day, setDay] = useState<RouteDay | null>(activity?.day ?? null);
    const [changing, setChanging] = useState(false);
    const [draft, setDraft] = useState<Draft>(EMPTY_DRAFT);
    const [info, setInfo] = useState<TrackInfo>({
        name: activity?.name ?? '', activityType: activity?.activityType ?? 'hiking', visibility: activity?.visibility ?? 'private',
    });
    const [confirming, setConfirming] = useState(false);
    const [saved, setSaved] = useState<{ day: RouteDay; published: boolean } | null>(null);

    if (!activity || !isMine(activity, user?.id)) {
        return <Redirect href="/meus" />;
    }
    if (saved) {
        return <DaySaved {...saved} waiting={unsent.some((a) => a.id === activity.id)} />;
    }

    const tooShort = line.length < 2;
    const follow = activity.following ? getFollow() : null;
    // Só se larga o trilho quando se chegou ao fim; a meio pode-se continuar amanhã.
    const arrived = follow !== null && (activity.along ?? 0) > (cumulative(follow.line).at(-1) ?? 0) * 0.95;
    const seconds = activeSeconds(activity, activity.last?.time, autoPause);

    const options: DayOption[] = [];
    if (activity.day) {
        options.push({ ...activity.day, detail: activity.day.name });
    } else if (next?.phase === 'ongoing') {
        options.push({
            slug: next.itinerary.slug, route: next.itinerary.name, legId: next.leg.id, day: next.day, name: next.leg.name,
            detail: `${next.leg.name}, ${km(next.leg.distance_m)}`,
        });
    }

    const save = (publish: boolean) => {
        if (!user) {
            return;
        }
        saveForSending({
            ...activity, ...(day ? { visibility: 'private' as const } : info), day, userId: user.id,
            name: day ? day.name : info.name.trim() || activity.name,
        });
        if (day && publish) {
            queueEntry({ userId: user.id, slug: day.slug, route: day.route, legId: day.legId, at: null }, draft,
                `${day.day === null ? day.name : `Dia ${day.day}`} feito: ${km(activity.distance)}`, draft.text.trim() === '');
        }
        if (arrived && !busyRecorder) {
            setFollow(null);
        }
        void syncPending(user.id).then(refresh);
        if (day) {
            setSaved({ day, published: publish });
        } else {
            router.dismissTo('/meus');
        }
    };

    const keepGoing = async () => {
        // Se o GPS não ligar fica reaberta, em pausa: o ecrã da gravação deixa tentar outra vez.
        await reopen(activity.id).catch(() => undefined);
        router.replace('/copiloto');
    };

    return (
        <KeyboardAvoidingView style={{ flex: 1 }} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
            <StatusBar style="light" />
            <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ paddingBottom: 20 }}>
                <View style={{ backgroundColor: colors.forest, paddingTop: insets.top + 22, paddingHorizontal: 16, paddingBottom: 20, flexDirection: 'row', gap: 12 }}>
                    <View style={{ flex: 1, gap: 10 }}>
                        <Title size={26} color="#FFFFFF">{arrived ? 'Chegaste!' : 'Saída gravada'}</Title>
                        <Text size={42} weight="display" color="#FFFFFF">{km(activity.distance)}</Text>
                        <View style={{ flexDirection: 'row', gap: 22 }}>
                            <Fact value={duration(seconds)} label="a andar" />
                            <Fact value={`↑ ${thousands(Math.round(activity.gain))} m`} label="subida" />
                        </View>
                    </View>
                    {!tooShort && <TrackShape line={line} width={110} height={140} radius={16} />}
                </View>
                <View style={{ padding: 16, gap: 18 }}>
                    <ErrorText>{activity.error}</ErrorText>
                    {tooShort ? (
                        <Text color={colors.muted} style={{ lineHeight: 22 }}>
                            Esta saída é curta demais para guardar: o GPS ainda não tinha dado posições suficientes. Podes continuar a gravar ou apagar.
                        </Text>
                    ) : !user ? (
                        <Text style={{ lineHeight: 22 }}>
                            Está guardada neste telemóvel. Entra na tua conta para a guardares no james e a juntares a uma rota.
                        </Text>
                    ) : (
                        <>
                            {day ? <DayStory key={day.slug} day={day} draft={draft} onChange={setDraft} /> : <TrackFields value={info} onChange={setInfo} />}
                            {day && !changing ? (
                                <View style={{ flexDirection: 'row', alignItems: 'center', gap: 10 }}>
                                    <View style={{ flex: 1 }}>
                                        <Text size={13} color={colors.muted}>Fica em</Text>
                                        <Text weight="semibold" style={{ lineHeight: 20 }}>{dayTitle(day)}</Text>
                                    </View>
                                    <Button title="Mudar" kind="outline" small onPress={() => setChanging(true)} />
                                </View>
                            ) : (
                                <View style={{ gap: 8 }}>
                                    <Title size={19}>Faz parte de uma rota?</Title>
                                    <DayPicker options={options} value={day} onChange={setDay} />
                                </View>
                            )}
                        </>
                    )}
                </View>
            </ScrollView>
            <View style={[styles.bottom, { paddingBottom: insets.bottom + 8 }]}>
                {confirming ? (
                    <>
                        <Text weight="semibold" style={{ textAlign: 'center' }}>Apagar esta saída de vez?</Text>
                        <View style={{ flexDirection: 'row', gap: 10 }}>
                            <Button title="Não, manter" kind="outline" style={{ flex: 1 }} onPress={() => setConfirming(false)} />
                            <Button title="Apagar" style={{ flex: 1, backgroundColor: colors.danger }} onPress={() => {
                                discard(activity.id);
                                router.dismissTo('/');
                            }} />
                        </View>
                    </>
                ) : (
                    <>
                        {!tooShort && !user && <Button title="Entrar para guardar" onPress={() => router.push('/entrar')} />}
                        {!tooShort && user && (day ? (
                            <>
                                <Button title="Publicar no feed" disabled={!isReady(draft)} onPress={() => save(true)} />
                                <Button title="Guardar sem publicar" kind="outline" onPress={() => save(false)} />
                            </>
                        ) : <Button title="Guardar" onPress={() => save(false)} />)}
                        <View style={{ flexDirection: 'row', justifyContent: 'space-between' }}>
                            {busyRecorder || activity.status !== 'finished' ? <Button title="Voltar" kind="plain" small onPress={() => router.dismissTo('/')} />
                                : <Button title="Continuar a gravar" kind="plain" small onPress={() => void keepGoing()} />}
                            <Button title="Apagar" kind="danger" small onPress={() => setConfirming(true)} />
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
    bottom: { backgroundColor: colors.surface, borderTopWidth: 1, borderTopColor: colors.line, paddingHorizontal: 16, paddingTop: 12, gap: 8 },
});
