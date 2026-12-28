import { useLocalSearchParams, useRouter } from 'expo-router';
import { useMemo, useState } from 'react';
import { ScrollView, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { EntryCard } from '@/components/entry-card';
import { Map } from '@/components/map';
import { RouteCrew } from '@/components/route-crew';
import { SealButton } from '@/components/seal-button';
import { BackButton, Button, Card, Label, Notice, OfflineBanner, Segmented, Text, Title, Touch } from '@/components/ui';
import { followLeg, setFollow, useFollow } from '@/lib/follow';
import { climb, km, plural } from '@/lib/format';
import { boundsOf, mergeBounds } from '@/lib/geo';
import { colors, poiTabs } from '@/lib/theme';
import type { ItineraryDetail, Leg, PoiGroup } from '@/lib/types';
import { useApi } from '@/lib/use-api';
import { useSession } from '@/lib/session';
import { useRecorder } from '@/recording/recorder';

const VISIBILITY = { public: 'pública', unlisted: 'por link', private: 'privada' };
const GROUPS = poiTabs.filter((t) => t.key !== 'beber') as readonly { key: PoiGroup; name: string; color: string }[];

export default function ItineraryScreen() {
    const { slug } = useLocalSearchParams<{ slug: string }>();
    const router = useRouter();
    const insets = useSafeAreaInsets();
    const { data, error, stale, reload, setData } = useApi<ItineraryDetail>(`itineraries/${encodeURIComponent(slug)}`);
    const follow = useFollow();
    const recording = useRecorder().activity !== null;
    const { user } = useSession();
    const [tab, setTab] = useState<'legs' | 'feed'>('legs');
    const [picked, setPicked] = useState<number | null>(null);
    const itinerary = data?.data;
    const legs = useMemo(() => itinerary?.legs ?? [], [itinerary]);
    // Abre na etapa que se está a seguir, se for desta rota.
    const followed = follow?.itinerarySlug === slug ? follow.legId : null;
    const leg = legs.find((l) => l.id === (picked ?? followed)) ?? legs[0];
    const pickedLeg = picked === null ? undefined : leg;
    const target = useMemo(() => {
        const bounds = pickedLeg
            ? boundsOf(pickedLeg.track.geometry.coordinates)
            : mergeBounds(legs.map((l) => boundsOf(l.track.geometry.coordinates)));

        return bounds ? { key: `leg-${pickedLeg?.id ?? 'all'}`, bounds } : null;
    }, [legs, pickedLeg]);

    if (!itinerary) {
        return (
            <View style={{ flex: 1, paddingTop: insets.top + 8 }}>
                <View style={{ paddingHorizontal: 12 }}><BackButton /></View>
                <Notice loading={!error} text={error} onRetry={() => void reload()} />
            </View>
        );
    }

    const { totals } = itinerary;
    const groups = Array.isArray(itinerary.poi_groups) || !leg ? {} : (itinerary.poi_groups[leg.id] ?? {});

    const begin = (chosen: Leg) => {
        setFollow(followLeg(itinerary, chosen));
        router.push('/preparar');
    };

    return (
        <View style={{ flex: 1 }}>
            <ScrollView contentContainerStyle={{ paddingBottom: insets.bottom + 24 }}>
                <View style={{ height: 250 }}>
                    <Map target={target} interactive={false} padding={{ top: insets.top + 44, right: 32, bottom: 22, left: 32 }}
                        lines={legs.map((l) => ({
                            id: String(l.id), coordinates: l.track.geometry.coordinates, dashed: l.kind === 'optional',
                            color: l.kind === 'optional' ? colors.variant : colors.forest, opacity: pickedLeg && pickedLeg.id !== l.id ? 0.35 : 1,
                        }))} />
                </View>
                <View style={{ padding: 16, gap: 12 }}>
                    <OfflineBanner visible={stale} />
                    <View style={{ gap: 3 }}>
                        <Label>Rota de {plural(totals.stages, 'dia', 'dias')} · {VISIBILITY[itinerary.visibility]}</Label>
                        <Title size={24}>{itinerary.name}</Title>
                        <Text size={14} color={colors.muted}>
                            {km(totals.distance_m)} · {climb(totals.elevation_gain_m)}
                            {totals.optional > 0 ? ` · ${plural(totals.optional, 'variante opcional', 'variantes opcionais')}` : ''}
                        </Text>
                        {itinerary.user && <Text size={14} color={colors.muted}>por {itinerary.user.name}</Text>}
                    </View>
                    <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' }}>
                        <SealButton path={`itineraries/${itinerary.slug}`} seals={data.meta.seals} canSeal={data.meta.can_seal} size={28}
                            onChange={(seals) => setData((d) => ({ ...d, meta: { ...d.meta, seals } }))} />
                        {leg && (recording
                            ? <Button title="Voltar à gravação" kind="outline" small onPress={() => router.push('/copiloto')} />
                            : <Button title={`Começar ${leg.label.toLowerCase()}`} kind="go" small onPress={() => begin(leg)} />)}
                    </View>
                    {data.meta.crew && user && (data.meta.can_start || data.meta.crew.length > 1 || data.meta.crew.some((m) => m.started_at)) && (
                        <RouteCrew slug={itinerary.slug} crew={data.meta.crew} userId={user.id}
                            canStart={data.meta.can_start && totals.stages > 0} onChange={() => void reload()} />
                    )}
                    <Segmented label="Trilhos ou feed" value={tab} onChange={setTab}
                        options={[{ value: 'legs', label: 'Trilhos' }, { value: 'feed', label: `Feed${itinerary.entries.length ? ` (${itinerary.entries.length})` : ''}` }]} />

                    {tab === 'legs' ? (
                        <>
                            {itinerary.description && <Text color={colors.text} style={{ lineHeight: 22 }}>{itinerary.description}</Text>}
                            {leg && Object.keys(groups).length > 0 && (
                                <Card style={{ padding: 14, gap: 8 }}>
                                    <Text size={14} weight="bold">Pelo caminho: {leg.label.toLowerCase()}</Text>
                                    <View style={{ flexDirection: 'row' }}>
                                        {GROUPS.map((g) => (
                                            <View key={g.key} style={{ flex: 1 }}>
                                                <Text size={20} weight="display" color={g.color}>{groups[g.key] ?? 0}</Text>
                                                <Text size={13} color={colors.muted}>{g.name}</Text>
                                            </View>
                                        ))}
                                    </View>
                                </Card>
                            )}
                            {legs.map((l) => <LegRow key={l.id} leg={l} selected={l.id === leg?.id} onPress={() => setPicked(l.id)} />)}
                            {legs.length === 0 && <Notice text="Esta rota ainda não tem trilhos." />}
                        </>
                    ) : (
                        <>
                            {itinerary.entries.map((entry) => (
                                <EntryCard key={entry.id} entry={entry} inItinerary onSeals={(seals) => setData((d) => ({
                                    ...d, data: { ...d.data, entries: d.data.entries.map((e) => (e.id === entry.id ? { ...e, seals } : e)) },
                                }))} />
                            ))}
                            {itinerary.entries.length === 0 && (
                                <Notice text={itinerary.feed_hidden ? 'O feed desta rota é só para convidados.' : 'Ainda não há publicações nesta rota.'} />
                            )}
                        </>
                    )}
                </View>
            </ScrollView>
            <View style={{ position: 'absolute', top: insets.top + 4, left: 12 }}><BackButton floating /></View>
        </View>
    );
}

function LegRow({ leg, selected, onPress }: { leg: Leg; selected: boolean; onPress: () => void }) {
    const optional = leg.kind === 'optional';

    return (
        <Touch onPress={onPress} accessibilityState={{ selected }} style={{
            flexDirection: 'row', gap: 12, alignItems: 'center', backgroundColor: colors.surface, borderRadius: 14, padding: 12,
            borderWidth: 2, borderColor: selected ? (optional ? colors.variant : colors.forest) : colors.surface,
        }}>
            <View style={{ width: 34, height: 34, borderRadius: 17, alignItems: 'center', justifyContent: 'center', backgroundColor: optional ? '#F8E6DA' : colors.chip }}>
                <Text size={14} weight="bold" color={optional ? colors.variant : colors.forest}>{leg.day ?? 'V'}</Text>
            </View>
            <View style={{ flex: 1, gap: 1 }}>
                <Text weight="semibold" style={{ lineHeight: 19 }}>{leg.name}</Text>
                <Text size={13} color={colors.muted}>
                    {optional ? `Variante${leg.alternative_to_label ? ` a ${leg.alternative_to_label.toLowerCase()}` : ''} · ` : ''}{climb(leg.track.elevation_gain_m)}
                </Text>
            </View>
            <Text size={14} weight="bold">{km(leg.track.distance_m)}</Text>
        </Touch>
    );
}
