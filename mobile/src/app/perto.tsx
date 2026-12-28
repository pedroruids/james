import { useRouter } from 'expo-router';
import { useMemo, useState } from 'react';
import { FlatList, ScrollView, StyleSheet, useWindowDimensions, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { Map } from '@/components/map';
import type { MapLine, MapTarget } from '@/components/map-types';
import { PoiSheet, type NearbyPoi } from '@/components/poi-sheet';
import { BackButton, Chip, IconButton, Label, Notice, Text, Title, Touch } from '@/components/ui';
import { aroundMe, buildRoute, climbBetween, locate, OFF_ROUTE_M, travelTime } from '@/lib/copilot';
import { setFollow, toPoi, useFollow } from '@/lib/follow';
import { climb, duration, km, shortDistance } from '@/lib/format';
import { boundsOf, growBounds } from '@/lib/geo';
import { activityColor, colors, modeOf, poiColor, poiTab, poiTabs, type PoiTab } from '@/lib/theme';
import type { PoiCollection, TrackPage } from '@/lib/types';
import { useApi } from '@/lib/use-api';
import { usePosition } from '@/lib/use-position';
import { useRecorder } from '@/recording/recorder';

const AROUND_M = 5000;
const SHEET_CLOSED = 116;

/** O mapa com o que há à minha volta ou, a seguir um trilho, o que vem a seguir. */
export default function Nearby() {
    const insets = useSafeAreaInsets();
    const router = useRouter();
    const { height } = useWindowDimensions();
    const follow = useFollow();
    const recorder = useRecorder();
    const { position, status } = usePosition();
    const [open, setOpen] = useState(true);
    const [tab, setTab] = useState<PoiTab>('dormir');
    const [selected, setSelected] = useState<NearbyPoi | null>(null);
    const [centered, setCentered] = useState(0);

    const mode = recorder.activity?.mode ?? modeOf(follow?.activityType ?? 'hiking');
    const route = useMemo(() => (follow ? buildRoute(follow.line, follow.pois) : null), [follow]);
    const here = route && position ? locate(route, position, recorder.activity?.along ?? null) : null;
    // Longe do trilho (em casa, a planear) conta-se desde o início.
    const onRoute = here !== null && here.offset <= OFF_ROUTE_M * 5;
    const along = onRoute ? here.along : 0;

    // Só se pede outra vez à API depois de andar cerca de 1 km.
    const spot = position && (follow === null || !follow.poisReady)
        ? ([Number(position[0].toFixed(2)), Number(position[1].toFixed(2))] as const) : null;
    const bbox = spot ? growBounds([spot[0], spot[1], spot[0], spot[1]], AROUND_M).map((n) => n.toFixed(4)).join(',') : null;
    const around = useApi<PoiCollection>(bbox && `pois?bbox=${bbox}`);
    const tracks = useApi<TrackPage>(bbox && !follow ? `tracks?bbox=${bbox}&per_page=30` : null);

    const pois: NearbyPoi[] = useMemo(() => {
        if (route && follow?.poisReady) {
            return route.pois.filter((p) => p.along >= along - 50).map((p) => ({ ...p, along: Math.max(0, p.along - along) }));
        }

        return position && around.data ? aroundMe(position, around.data.features.map(toPoi)) : [];
    }, [route, follow, along, position, around.data]);
    const alongRoute = follow?.poisReady === true;
    const counts = useMemo(() => {
        const result: Partial<Record<PoiTab, number>> = {};
        pois.forEach((p) => {
            const key = poiTab(p.group, p.category);
            result[key] = (result[key] ?? 0) + 1;
        });

        return result;
    }, [pois]);
    const listed = pois.filter((p) => poiTab(p.group, p.category) === tab);

    const lines: MapLine[] = follow
        ? [{ id: 'follow', coordinates: follow.line, color: colors.forest, width: 6 }]
        : (tracks.data?.data ?? []).flatMap((t) => (t.geometry
            ? [{ id: `t${t.id}`, coordinates: t.geometry.coordinates, color: activityColor(t.activity_type), width: 3, opacity: 0.75 }] : []));

    const sheet = open ? Math.round(height * 0.44) : SHEET_CLOSED;
    const target = useMemo<MapTarget | null>(() => {
        if (selected) {
            return { key: `poi-${selected.id}`, center: selected.lngLat, zoom: 15 };
        }
        if (centered > 0 && position) {
            return { key: `me-${centered}`, center: position, zoom: 14 };
        }
        const bounds = follow && boundsOf(follow.line);
        if (bounds) {
            return { key: `follow-${follow.trackId}`, bounds };
        }

        return position ? { key: 'me', center: position, zoom: 13 } : null;
    }, [selected, centered, position, follow]);

    const pick = (poi: NearbyPoi | undefined) => {
        if (poi) {
            setSelected(poi);
            setOpen(true);
        }
    };

    return (
        <View style={{ flex: 1, backgroundColor: colors.mapGround }}>
            <Map lines={lines} position={position} target={target}
                points={listed.slice(0, 200).map((p) => ({ id: p.id, lngLat: p.lngLat, color: poiColor(p.group, p.category), selected: p.id === selected?.id }))}
                padding={{ top: insets.top + (follow ? 200 : 60), right: 36, bottom: sheet + 24, left: 36 }}
                onPressPoint={(id) => pick(pois.find((p) => p.id === id))} />

            <View pointerEvents="box-none" style={{ position: 'absolute', top: insets.top + 8, left: 12, right: 12, gap: 10 }}>
                {follow && route && (
                    <View style={styles.stage}>
                        <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
                            <Label style={{ flex: 1 }}>{follow.context ?? 'A seguir'}</Label>
                            {follow.itinerarySlug && (
                                <Touch style={styles.pill} onPress={() => router.push({ pathname: '/rota/[slug]', params: { slug: follow.itinerarySlug! } })}>
                                    <Text size={13} weight="semibold" color={colors.forest}>Etapas</Text>
                                </Touch>
                            )}
                            {!recorder.activity && (
                                <Touch style={styles.pill} accessibilityLabel="Deixar de seguir" onPress={() => {
                                    setSelected(null);
                                    setFollow(null);
                                }}>
                                    <Text size={13} weight="semibold" color={colors.forest}>Largar</Text>
                                </Touch>
                            )}
                        </View>
                        <Title size={19}>{follow.name}</Title>
                        <View style={styles.progress}>
                            <View style={{ width: `${route.length ? (along / route.length) * 100 : 0}%`, height: '100%', backgroundColor: colors.forest }} />
                        </View>
                        <Progress along={along} length={route.length} climbLeft={climbBetween(route, along)} mode={mode} />
                    </View>
                )}
                <View style={{ flexDirection: 'row', gap: 8 }}>
                    <BackButton floating />
                    <IconButton icon="target" label="Centrar em mim" floating onPress={() => {
                        setSelected(null);
                        setCentered((n) => n + 1);
                    }} />
                </View>
            </View>

            <View style={[styles.sheet, { height: sheet }]}>
                <Touch accessibilityLabel={open ? 'Encolher o painel' : 'Abrir o painel'} style={{ alignItems: 'center', height: 24, justifyContent: 'center' }}
                    onPress={() => setOpen(!open)}>
                    <View style={{ width: 40, height: 5, borderRadius: 3, backgroundColor: colors.border }} />
                </Touch>
                {selected && open ? (
                    <PoiSheet key={selected.id} poi={selected} onRoute={alongRoute} onClose={() => setSelected(null)} />
                ) : (
                    <>
                        <View style={{ paddingHorizontal: 16, paddingBottom: 8 }}>
                            <Title size={20}>À minha volta</Title>
                            <Text size={13} color={colors.muted}>
                                {alongRoute
                                    ? (onRoute ? 'Daqui até ao fim do trilho' : 'Desde o início do trilho')
                                    : 'Até 5 km, em linha reta'}
                            </Text>
                        </View>
                        <ScrollView horizontal showsHorizontalScrollIndicator={false} style={{ flexGrow: 0, flexShrink: 0 }}
                            contentContainerStyle={{ gap: 8, paddingHorizontal: 16, paddingBottom: 10 }}>
                            {poiTabs.map((t) => (
                                <Chip key={t.key} label={t.name} dot={t.color} count={counts[t.key] ?? 0} selected={tab === t.key} onPress={() => {
                                    setTab(t.key);
                                    setOpen(true);
                                }} />
                            ))}
                        </ScrollView>
                        {open && (
                            <FlatList data={listed} keyExtractor={(p) => String(p.id)} style={{ flex: 1, borderTopWidth: 1, borderTopColor: colors.chip }}
                                renderItem={({ item }) => <PoiRow poi={item} mode={mode} onRoute={alongRoute} onPress={() => pick(item)} />}
                                ListEmptyComponent={<Empty status={status} waiting={!alongRoute && (position === null || around.loading)} error={alongRoute ? null : around.error} />} />
                        )}
                    </>
                )}
            </View>
        </View>
    );
}

function Progress({ along, length, climbLeft, mode }: { along: number; length: number; climbLeft: number; mode: 'foot' | 'bike' }) {
    return (
        <View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: 8 }}>
            <Text size={13} color={colors.muted}>
                <Text size={13} weight="bold">{km(along)}</Text> de {km(length)}
            </Text>
            <Text size={13} color={colors.muted}>
                Faltam <Text size={13} weight="bold">{duration(travelTime(length - along, climbLeft, mode))}</Text> · {climb(climbLeft)}
            </Text>
        </View>
    );
}

function PoiRow({ poi, mode, onRoute, onPress }: { poi: NearbyPoi; mode: 'foot' | 'bike'; onRoute: boolean; onPress: () => void }) {
    return (
        <Touch onPress={onPress} style={styles.poi}>
            <View style={{ width: 62 }}>
                <Text size={15} weight="bold" color={colors.forest}>{shortDistance(poi.along)}</Text>
                {onRoute && <Text size={12} color={colors.muted}>{duration(travelTime(poi.along, 0, mode))}</Text>}
            </View>
            <View style={{ flex: 1, gap: 1 }}>
                <Text weight="semibold" numberOfLines={1}>{poi.name}</Text>
                <Text size={13} color={colors.muted} numberOfLines={1}>
                    {poi.categoryName}{poi.detour > 50 ? ` · desvio de ${shortDistance(poi.detour)}` : ''}{poi.stamps ? ' · carimba' : ''}
                </Text>
            </View>
        </Touch>
    );
}

function Empty({ status, waiting, error }: { status: string; waiting: boolean; error: string | null }) {
    if (status === 'denied') {
        return <Notice text="Para veres o que há à tua volta, autoriza a localização do james nas definições do telemóvel." />;
    }
    if (status === 'off') {
        return <Notice text="A localização está desligada neste telemóvel." />;
    }

    return <Notice loading={waiting && !error} text={error ?? 'Não há nada desta categoria por aqui.'} />;
}

const styles = StyleSheet.create({
    stage: {
        backgroundColor: colors.surface, borderRadius: 18, paddingVertical: 12, paddingHorizontal: 14, gap: 8,
        shadowColor: colors.ink, shadowOpacity: 0.14, shadowRadius: 12, shadowOffset: { width: 0, height: 4 }, elevation: 5,
    },
    pill: { backgroundColor: colors.chip, borderRadius: 18, paddingHorizontal: 13, minHeight: 36, justifyContent: 'center' },
    progress: { height: 6, borderRadius: 3, backgroundColor: colors.line, overflow: 'hidden' },
    sheet: {
        position: 'absolute', left: 0, right: 0, bottom: 0, backgroundColor: colors.surface, borderTopLeftRadius: 22, borderTopRightRadius: 22,
        shadowColor: colors.ink, shadowOpacity: 0.12, shadowRadius: 14, shadowOffset: { width: 0, height: -6 }, elevation: 8, overflow: 'hidden',
    },
    poi: { flexDirection: 'row', gap: 10, paddingHorizontal: 16, paddingVertical: 11, borderBottomWidth: 1, borderBottomColor: colors.chip, alignItems: 'center' },
});
