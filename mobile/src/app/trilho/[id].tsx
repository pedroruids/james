import * as Linking from 'expo-linking';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useEffect, useMemo, useState } from 'react';
import { ScrollView, StyleSheet, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { DeviceSheet } from '@/components/device-sheet';
import { Map } from '@/components/map';
import { ElevationProfile } from '@/components/profile';
import { SealButton } from '@/components/seal-button';
import { Choice, Sheet } from '@/components/sheet';
import { WhoSees } from '@/components/track-fields';
import { TrackWeather } from '@/components/weather';
import { BackButton, Button, Card, ErrorText, Label, LinkRow, Notice, OfflineBanner, Text, Title, Touch } from '@/components/ui';
import { api, errorMessage } from '@/lib/api';
import { API_URL } from '@/lib/config';
import { placeOnRoute, travelTime } from '@/lib/copilot';
import { followTrack, poisAlong, savedPois, savePois, setFollow, type Follow } from '@/lib/follow';
import { duration, km, plural, shortDistance, thousands } from '@/lib/format';
import { boundsOf, cumulative } from '@/lib/geo';
import { useSession } from '@/lib/session';
import { shareLink } from '@/lib/share';
import { activityColor, colors, modeOf, poiColor } from '@/lib/theme';
import type { Coordinate, Itinerary, Track, TrackDetail } from '@/lib/types';
import { useApi, usePages } from '@/lib/use-api';
import { useRecorder } from '@/recording/recorder';

export default function TrackScreen() {
    const { id } = useLocalSearchParams<{ id: string }>();
    const router = useRouter();
    const insets = useSafeAreaInsets();
    const { data, error, stale, reload, setData } = useApi<TrackDetail>(`tracks/${encodeURIComponent(id)}`);
    const recording = useRecorder().activity !== null;
    const { user } = useSession();
    const [sending, setSending] = useState(false);
    const [joining, setJoining] = useState(false);
    const [failed, setFailed] = useState<string | null>(null);
    const track = data?.data;
    const line = track?.geometry?.coordinates;
    const target = useMemo(() => {
        const bounds = line && boundsOf(line);

        return bounds ? { key: `track-${id}`, bounds } : null;
    }, [line, id]);

    if (!track || !line) {
        return (
            <View style={{ flex: 1, paddingTop: insets.top + 8 }}>
                <View style={{ paddingHorizontal: 12 }}><BackButton /></View>
                <Notice loading={!error} text={error} onRetry={() => void reload()} />
            </View>
        );
    }

    const setVisibility = async (visibility: Track['visibility']) => {
        const before = track.visibility;
        const show = (value: Track['visibility']) => setData((d) => ({ ...d, data: { ...d.data, visibility: value } }));
        setFailed(null);
        show(visibility);
        try {
            await api(`tracks/${track.id}`, { method: 'PATCH', body: { visibility } });
        } catch (e) {
            show(before);
            setFailed(errorMessage(e));
        }
    };

    const mine = user !== null && user !== undefined && track.user?.id === user.id;
    const color = activityColor(track.activity_type);
    const mode = modeOf(track.activity_type);
    const hasElevation = track.max_elevation_m !== null;

    return (
        <View style={{ flex: 1 }}>
            <ScrollView contentContainerStyle={{ paddingBottom: 24 }}>
                <View style={{ height: 270 }}>
                    <Map lines={[{ id: 'track', coordinates: line, color }]} target={target} interactive={false}
                        padding={{ top: insets.top + 44, right: 36, bottom: 24, left: 36 }} />
                </View>
                <View style={{ padding: 16, gap: 14 }}>
                    <OfflineBanner visible={stale} />
                    <View style={{ gap: 3 }}>
                        <Label color={color}>{track.activity_label}{track.visibility === 'private' ? ' · só para ti' : ''}</Label>
                        <Title size={24}>{track.name}</Title>
                        {track.user && <Text size={14} color={colors.muted}>por {track.user.name}</Text>}
                    </View>
                    <View style={{ flexDirection: 'row' }}>
                        <Stat label="Distância" value={km(track.distance_m)} />
                        <Stat label="Subida" value={hasElevation ? `${thousands(Math.round(track.elevation_gain_m ?? 0))} m` : 'sem dados'} />
                        <Stat label={mode === 'bike' ? 'De bicicleta' : 'A pé'} value={duration(travelTime(track.distance_m, track.elevation_gain_m ?? 0, mode))} />
                    </View>
                    {hasElevation && (
                        <Card style={{ padding: 14, gap: 8 }}>
                            <View style={{ flexDirection: 'row', justifyContent: 'space-between' }}>
                                <Text size={14} weight="bold">Altimetria</Text>
                                <Text size={13} color={colors.muted}>{Math.round(track.min_elevation_m ?? 0)} a {thousands(Math.round(track.max_elevation_m ?? 0))} m</Text>
                            </View>
                            <ElevationProfile line={line} />
                        </Card>
                    )}
                    {data.meta.seals.count + Number(data.meta.can_seal) > 0 && (
                        <View style={{ flexDirection: 'row', alignItems: 'center', gap: 10 }}>
                            <SealButton path={`tracks/${track.id}`} seals={data.meta.seals} canSeal={data.meta.can_seal} size={30}
                                onChange={(seals) => setData((d) => ({ ...d, meta: { ...d.meta, seals } }))} />
                            <Text size={13} color={colors.muted}>{data.meta.seals.count === 1 ? 'carimbo' : 'carimbos'}</Text>
                        </View>
                    )}
                    <TrackWeather trackId={track.id} />
                    <Places trackId={track.id} line={line} />
                    {track.description && <Text color={colors.text} style={{ lineHeight: 22 }}>{track.description}</Text>}
                    {mine && (
                        <Card style={{ padding: 14, gap: 8 }}>
                            <WhoSees value={track.visibility} onChange={(v) => void setVisibility(v)} />
                            <ErrorText>{failed}</ErrorText>
                        </Card>
                    )}
                    <Card>
                        <LinkRow icon="device" title="Enviar para o dispositivo" detail="Karoo, Garmin, Wahoo ou outro" onPress={() => setSending(true)} />
                        <LinkRow icon="route" title="Juntar a uma rota" detail="Fica como último dia" onPress={() => (user ? setJoining(true) : router.push('/entrar'))} />
                        {track.visibility === 'public' && (
                            <LinkRow icon="share" title="Partilhar" onPress={() => void shareLink(`${API_URL}/tracks/${track.id}`, track.name)} />
                        )}
                        <LinkRow icon="globe" title="Abrir no site" detail="Para editar o traçado" last
                            onPress={() => void Linking.openURL(`${API_URL}/tracks/${track.id}`)} />
                    </Card>
                </View>
            </ScrollView>
            <View style={{ position: 'absolute', top: insets.top + 4, left: 12 }}><BackButton floating /></View>
            <DeviceSheet open={sending} onClose={() => setSending(false)} path={`tracks/${track.id}`} name={track.name} />
            {joining && user && <JoinRoute trackId={track.id} userId={user.id} onClose={() => setJoining(false)} />}
            <View style={[styles.bottom, { paddingBottom: insets.bottom + 12 }]}>
                {recording ? <Button title="Voltar à gravação" kind="outline" onPress={() => router.push('/copiloto')} /> : (
                    <Button title="Seguir este trilho" kind="go" onPress={() => {
                        setFollow(followTrack(track));
                        router.push('/preparar');
                    }} />
                )}
            </View>
        </View>
    );
}

/** Os sítios no caminho, pela ordem em que aparecem. */
function Places({ trackId, line }: { trackId: number; line: Coordinate[] }) {
    const router = useRouter();
    const [pois, setPois] = useState<Follow['pois'] | null>(() => savedPois(trackId));
    const [all, setAll] = useState(false);
    const places = useMemo(() => (pois ? placeOnRoute(line, cumulative(line), pois, 500) : []), [pois, line]);

    useEffect(() => {
        poisAlong(line).then((found) => {
            savePois(trackId, found);
            setPois(found);
        }).catch(() => undefined); // Sem rede fica o que já estava guardado.
    }, [trackId, line]);

    if (places.length === 0) {
        return null;
    }

    return (
        <Card style={{ padding: 14, gap: 4 }}>
            <Text size={14} weight="bold">{plural(places.length, 'sítio', 'sítios')} no caminho</Text>
            {places.slice(0, all ? undefined : 4).map((p) => (
                <Touch key={p.id} onPress={() => router.push({ pathname: '/sitio/[id]', params: { id: p.id } })}
                    style={{ flexDirection: 'row', alignItems: 'center', gap: 10, minHeight: 46 }}>
                    <View style={{ width: 11, height: 11, borderRadius: 6, backgroundColor: poiColor(p.group, p.category) }} />
                    <View style={{ flex: 1 }}>
                        <Text size={14} weight="semibold" numberOfLines={1}>{p.name}</Text>
                        <Text size={13} color={colors.muted}>{p.categoryName}{p.detour > 50 ? `, a ${shortDistance(p.detour)} do trilho` : ''}</Text>
                    </View>
                    <Text size={13} color={colors.muted}>{km(p.along)}</Text>
                </Touch>
            ))}
            {places.length > 4 && <Button title={all ? 'Ver menos' : 'Ver todos'} kind="plain" small onPress={() => setAll(!all)} />}
        </Card>
    );
}

/** Junta o trilho, como último dia, a uma das minhas rotas. */
function JoinRoute({ trackId, userId, onClose }: { trackId: number; userId: number; onClose: () => void }) {
    const router = useRouter();
    const list = usePages<Itinerary>('itineraries?mine=1');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const routes = (list.data ?? []).filter((r) => r.user?.id === userId);

    const join = async (slug: string) => {
        setBusy(true);
        setError(null);
        try {
            await api(`itineraries/${encodeURIComponent(slug)}/legs`, { method: 'POST', body: { track_id: trackId } });
            onClose();
            router.push({ pathname: '/rota/[slug]', params: { slug } });
        } catch (e) {
            setError(errorMessage(e));
            setBusy(false);
        }
    };

    return (
        <Sheet open title="Juntar a que rota?" onClose={onClose}>
            <ErrorText>{error}</ErrorText>
            {routes.map((r) => <Choice key={r.id} icon="route" title={r.name} detail={`Fica no dia ${r.stages_count + 1}`} disabled={busy} onPress={() => void join(r.slug)} />)}
            {list.hasMore && <Button title="Ver mais" kind="outline" small onPress={list.loadMore} />}
            {routes.length === 0 && <Notice loading={list.loading} text={list.error ?? 'Ainda não tens rotas.'} />}
            <Choice icon="plus" title="Rota nova com este trilho" detail="Abre no site" onPress={() => void Linking.openURL(`${API_URL}/rotas/criar?trilhos=${trackId}`)} />
        </Sheet>
    );
}

function Stat({ label, value }: { label: string; value: string }) {
    return (
        <View style={{ flex: 1, gap: 2 }}>
            <Text size={12} color={colors.muted}>{label}</Text>
            <Text size={18} weight="display">{value}</Text>
        </View>
    );
}

const styles = StyleSheet.create({
    bottom: { backgroundColor: colors.surface, borderTopWidth: 1, borderTopColor: colors.line, paddingHorizontal: 16, paddingTop: 12 },
});
