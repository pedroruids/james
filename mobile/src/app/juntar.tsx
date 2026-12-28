import { randomUUID } from 'expo-crypto';
import * as DocumentPicker from 'expo-document-picker';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { KeyboardAvoidingView, Platform, ScrollView, StyleSheet, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { DayPicker, type DayOption } from '@/components/day-picker';
import { DaySaved, DayStory } from '@/components/day-story';
import { isReady } from '@/components/entry-fields';
import { Icon } from '@/components/icon';
import { SignInCard } from '@/components/sign-in-card';
import { TrackFields, type TrackInfo } from '@/components/track-fields';
import { Button, Card, ErrorText, Notice, Text, Title, TopBar } from '@/components/ui';
import { api, authHeaders, errorMessage, parseResponse } from '@/lib/api';
import { API_URL } from '@/lib/config';
import { EMPTY_DRAFT, type Draft } from '@/lib/draft';
import { climb, dayOf, duration, km } from '@/lib/format';
import { useSession } from '@/lib/session';
import { colors } from '@/lib/theme';
import type { DayMatch, ItineraryDetail, SavedTrack } from '@/lib/types';
import { useApi } from '@/lib/use-api';
import { queueEntry } from '@/recording/outbox';
import { uploadFile } from '@/recording/send-file';
import { syncPending } from '@/recording/sync';
import type { RouteDay } from '@/recording/types';

/** Já fiz, tenho o ficheiro: carrega-se e diz-se a que dia pertence. `rota` e `dia` quando se vem desse dia. */
export default function AddFile() {
    const { rota, dia } = useLocalSearchParams<{ rota?: string; dia?: string }>();
    const insets = useSafeAreaInsets();
    const { user } = useSession();
    const [track, setTrack] = useState<SavedTrack | null>(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const choose = async () => {
        setError(null);
        try {
            const picked = await DocumentPicker.getDocumentAsync({ type: '*/*', copyToCacheDirectory: true });
            const file = picked.canceled ? null : picked.assets[0];
            if (!file) {
                return;
            }
            const extension = /\.(gpx|fit|tcx)$/i.exec(file.name)?.[1].toLowerCase();
            if (!extension) {
                setError('Escolhe um ficheiro GPX, FIT ou TCX.');

                return;
            }
            setBusy(true);
            const { status, body } = await uploadFile(`${API_URL}/api/tracks`,
                { uri: file.uri, field: 'file', mimeType: extension === 'fit' ? 'application/octet-stream' : 'application/xml', name: file.name },
                // A atividade certa vem depois: a da rota, ou a que se escolher.
                { visibility: 'private', activity_type: 'hiking', client_ref: randomUUID() }, { Accept: 'application/json', ...authHeaders() });
            setTrack(parseResponse<{ data: SavedTrack }>(status, body).data);
        } catch (e) {
            setError(e instanceof TypeError ? 'Sem ligação ao james. Confirma a rede e tenta outra vez.' : errorMessage(e));
        }
        setBusy(false);
    };

    if (track && user) {
        return <Place track={track} userId={user.id} slug={rota} legId={dia ? Number(dia) : null} />;
    }

    return (
        <View style={{ flex: 1 }}>
            <TopBar title="Juntar o que já fiz" />
            <View style={{ flex: 1, padding: 16, paddingBottom: insets.bottom + 16, gap: 14 }}>
                {user ? (
                    <Card style={{ padding: 20, gap: 14, alignItems: 'center' }}>
                        <Icon name="file" size={40} color={colors.forest} />
                        <Text style={{ textAlign: 'center', lineHeight: 22 }}>
                            Escolhe o ficheiro que o teu relógio ou ciclocomputador gravou: GPX, FIT ou TCX.
                        </Text>
                        <Text size={13} color={colors.muted} style={{ textAlign: 'center', lineHeight: 19 }}>
                            O james vê a que dia da tua rota pertence. Fica só para ti até o publicares.
                        </Text>
                        <Button title="Escolher ficheiro" loading={busy} style={{ alignSelf: 'stretch' }} onPress={() => void choose()} />
                        <ErrorText>{error}</ErrorText>
                    </Card>
                ) : <SignInCard text="Para guardares um ficheiro precisas de conta. Depois de entrares voltas aqui." />}
            </View>
        </View>
    );
}

function Place({ track, userId, slug, legId }: { track: SavedTrack; userId: number; slug?: string; legId: number | null }) {
    const router = useRouter();
    const insets = useSafeAreaInsets();
    const { refresh } = useSession();
    const matches = useApi<{ data: DayMatch[] }>(`tracks/${track.id}/matches`);
    const chosen = useApi<ItineraryDetail>(slug ? `itineraries/${encodeURIComponent(slug)}` : null);
    // undefined: ainda não escolheu, vale a primeira sugestão.
    const [picked, setPicked] = useState<RouteDay | null | undefined>(undefined);
    const [info, setInfo] = useState<TrackInfo>({ name: track.name, activityType: track.activity_type, visibility: 'private' });
    const [draft, setDraft] = useState<Draft>(EMPTY_DRAFT);
    const [busy, setBusy] = useState<'publish' | 'save' | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [saved, setSaved] = useState<{ day: RouteDay; published: boolean } | null>(null);

    if (saved) {
        return <DaySaved {...saved} waiting={false} />;
    }
    if ((matches.loading && !matches.data) || (slug && chosen.loading && !chosen.data)) {
        return (
            <View style={{ flex: 1 }}>
                <TopBar title="Juntar o que já fiz" />
                <Notice loading />
            </View>
        );
    }

    const leg = chosen.data?.data.legs.find((l) => l.id === legId);
    const options: DayOption[] = [
        ...(leg && chosen.data ? [{ slug: chosen.data.data.slug, route: chosen.data.data.name, legId: leg.id, day: leg.day, name: leg.name, activityType: chosen.data.data.activity_type, detail: leg.name }] : []),
        ...(matches.data?.data ?? []).filter((m) => m.leg_id !== leg?.id).map((m) => ({
            slug: m.itinerary.slug, route: m.itinerary.name, legId: m.leg_id, day: m.day, name: m.leg_name, activityType: m.itinerary.activity_type,
            detail: `${m.leg_name} · ${Math.round(m.share * 100)}% do caminho é o mesmo${m.same_date ? ', no mesmo dia' : ''}`,
        })),
    ];
    const day = picked === undefined ? (options[0] ?? null) : picked;

    const save = async (publish: boolean) => {
        setBusy(publish ? 'publish' : 'save');
        setError(null);
        try {
            if (day) {
                await api(`tracks/${track.id}/itinerary`, { method: 'PUT', body: { itinerary: day.slug, leg_id: day.legId } });
                if (day.activityType && day.activityType !== track.activity_type) {
                    await api(`tracks/${track.id}`, { method: 'PATCH', body: { activity_type: day.activityType } });
                }
                if (publish) {
                    queueEntry({ userId, slug: day.slug, route: day.route, legId: day.legId, at: null }, draft,
                        `${day.day === null ? day.name : `Dia ${day.day}`} feito: ${km(track.distance_m)}`, draft.text.trim() === '');
                    void syncPending(userId);
                }
                setSaved({ day, published: publish });
            } else {
                await api(`tracks/${track.id}`, {
                    method: 'PATCH', body: { name: info.name.trim() || track.name, activity_type: info.activityType, visibility: info.visibility },
                });
                router.replace({ pathname: '/trilho/[id]', params: { id: track.id } });
            }
            void refresh();
        } catch (e) {
            setError(errorMessage(e));
        }
        setBusy(null);
    };

    return (
        <KeyboardAvoidingView style={{ flex: 1 }} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
            <TopBar title="Juntar o que já fiz" />
            <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ paddingHorizontal: 16, paddingBottom: 20, gap: 18 }}>
                <Card style={{ padding: 14, flexDirection: 'row', gap: 12, alignItems: 'center' }}>
                    <Icon name="check" color={colors.forest} />
                    <View style={{ flex: 1, gap: 2 }}>
                        <Text weight="semibold" numberOfLines={2}>{track.name}</Text>
                        <Text size={13} color={colors.muted}>
                            {[track.started_at && dayOf(new Date(track.started_at)), km(track.distance_m), climb(track.elevation_gain_m), track.duration_s && duration(track.duration_s)].filter(Boolean).join(' · ')}
                        </Text>
                    </View>
                </Card>
                <View style={{ gap: 8 }}>
                    <Title size={19}>{options.length > 0 ? 'É deste dia?' : 'Faz parte de uma rota?'}</Title>
                    <DayPicker options={options} value={day} onChange={setPicked} />
                </View>
                {day ? <DayStory key={day.slug} day={day} draft={draft} onChange={setDraft} /> : <TrackFields value={info} onChange={setInfo} />}
            </ScrollView>
            <View style={[styles.bottom, { paddingBottom: insets.bottom + 10 }]}>
                <ErrorText>{error}</ErrorText>
                {day ? (
                    <>
                        <Button title="Publicar no feed" loading={busy === 'publish'} disabled={busy !== null || !isReady(draft)} onPress={() => void save(true)} />
                        <Button title="Guardar sem publicar" kind="outline" loading={busy === 'save'} disabled={busy !== null} onPress={() => void save(false)} />
                    </>
                ) : <Button title="Guardar" loading={busy !== null} onPress={() => void save(false)} />}
            </View>
        </KeyboardAvoidingView>
    );
}

const styles = StyleSheet.create({
    bottom: { backgroundColor: colors.surface, borderTopWidth: 1, borderTopColor: colors.line, paddingHorizontal: 16, paddingTop: 12, gap: 8 },
});
