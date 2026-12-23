import * as Linking from 'expo-linking';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useMemo } from 'react';
import { ScrollView, StyleSheet, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { Map } from '@/components/map';
import { ElevationProfile } from '@/components/profile';
import { SealButton } from '@/components/seal-button';
import { BackButton, Button, Card, Label, LinkRow, Notice, OfflineBanner, Text, Title } from '@/components/ui';
import { API_URL } from '@/lib/config';
import { travelTime } from '@/lib/copilot';
import { followTrack, setFollow } from '@/lib/follow';
import { duration, km, thousands } from '@/lib/format';
import { boundsOf } from '@/lib/geo';
import { activityColor, colors, modeOf } from '@/lib/theme';
import type { TrackDetail } from '@/lib/types';
import { useApi } from '@/lib/use-api';
import { useRecorder } from '@/recording/recorder';

export default function TrackScreen() {
    const { id } = useLocalSearchParams<{ id: string }>();
    const router = useRouter();
    const insets = useSafeAreaInsets();
    const { data, error, stale, reload, setData } = useApi<TrackDetail>(`tracks/${encodeURIComponent(id)}`);
    const recording = useRecorder().activity !== null;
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
                    {track.description && <Text color={colors.text} style={{ lineHeight: 22 }}>{track.description}</Text>}
                    <Card>
                        <LinkRow icon="globe" title="Abrir no site" detail="Editor de trilhos e GPX" last
                            onPress={() => void Linking.openURL(`${API_URL}/tracks/${track.id}`)} />
                    </Card>
                </View>
            </ScrollView>
            <View style={{ position: 'absolute', top: insets.top + 4, left: 12 }}><BackButton floating /></View>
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
