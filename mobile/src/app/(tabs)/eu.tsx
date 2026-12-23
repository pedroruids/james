import { useRouter } from 'expo-router';
import { useEffect, useRef, useState } from 'react';
import { FlatList, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { Icon } from '@/components/icon';
import { ListFooter } from '@/components/list-footer';
import { ItineraryCard, TrackCard } from '@/components/track-card';
import { Avatar, Button, Card, IconButton, OfflineBanner, Text, Title, Touch } from '@/components/ui';
import { climb, km, plural, thousands } from '@/lib/format';
import { useSession } from '@/lib/session';
import { colors } from '@/lib/theme';
import type { Itinerary, Track } from '@/lib/types';
import { usePages } from '@/lib/use-api';
import { syncPending, useUnsent } from '@/recording/sync';
import type { Activity } from '@/recording/types';

export default function Me() {
    const router = useRouter();
    const insets = useSafeAreaInsets();
    const { user, refresh } = useSession();
    const itineraries = usePages<Itinerary>('itineraries?mine=1');
    const tracks = usePages<Track>('tracks?mine=1&per_page=20');
    const unsent = useUnsent().filter((a) => a.userId === user?.id);
    const [syncing, setSyncing] = useState(false);

    // Uma gravação que saiu da fila já é um trilho no servidor.
    const before = useRef(unsent.length);
    const reloadTracks = tracks.reload;
    useEffect(() => {
        if (unsent.length < before.current) {
            void reloadTracks();
        }
        before.current = unsent.length;
    }, [unsent.length, reloadTracks]);

    if (!user) {
        return null;
    }

    const sync = async () => {
        setSyncing(true);
        await syncPending(user.id);
        await refresh();
        setSyncing(false);
    };

    return (
        <FlatList
            style={{ flex: 1 }}
            contentContainerStyle={{ paddingTop: insets.top + 14, paddingHorizontal: 16, paddingBottom: 44, gap: 12 }}
            data={tracks.data ?? []}
            keyExtractor={(track) => String(track.id)}
            renderItem={({ item }) => <TrackCard track={item} />}
            refreshing={false}
            onRefresh={() => void Promise.all([sync(), itineraries.reload(), tracks.reload()])}
            onEndReached={tracks.loadMore}
            onEndReachedThreshold={0.6}
            ListHeaderComponent={
                <View style={{ gap: 12 }}>
                    <View style={{ flexDirection: 'row', alignItems: 'center', gap: 12 }}>
                        <Avatar name={user.name} mine size={58} />
                        <View style={{ flex: 1 }}>
                            <Title size={24}>{user.name}</Title>
                            <Text size={14} color={colors.muted}>{plural(user.stats.tracks, 'trilho', 'trilhos')} · {plural(user.stats.itineraries, 'rota', 'rotas')}</Text>
                        </View>
                        <IconButton icon="settings" label="Definições" onPress={() => router.push('/definicoes')} />
                    </View>
                    <Card style={{ flexDirection: 'row', padding: 14 }}>
                        <Stat label="Nos meus trilhos" value={`${thousands(Math.round(user.stats.distance_m / 1000))} km`} />
                        <Stat label="Subida" value={climb(user.stats.elevation_gain_m)} />
                    </Card>
                    <OfflineBanner visible={tracks.stale} />
                    {unsent.length > 0 && (
                        <>
                            <Title size={19}>Por enviar</Title>
                            {unsent.map((activity) => <Unsent key={activity.id} activity={activity} />)}
                            {unsent.some((a) => a.status === 'pending' && !a.error) && (
                                <Button title="Enviar agora" kind="outline" small loading={syncing} onPress={() => void sync()} />
                            )}
                        </>
                    )}
                    {(itineraries.data?.length ?? 0) > 0 && (
                        <>
                            <Title size={19}>As minhas rotas</Title>
                            {itineraries.data!.map((itinerary) => <ItineraryCard key={itinerary.id} itinerary={itinerary} />)}
                            {itineraries.hasMore && <Button title="Ver mais rotas" kind="outline" small loading={itineraries.loadingMore} onPress={itineraries.loadMore} />}
                        </>
                    )}
                    <Title size={19}>Os meus trilhos</Title>
                </View>
            }
            ListFooterComponent={<ListFooter list={tracks} empty="Ainda não tens trilhos. Toca em Gravar para fazer o primeiro." />}
        />
    );
}

function Stat({ label, value }: { label: string; value: string }) {
    return (
        <View style={{ flex: 1, gap: 2 }}>
            <Text size={12} color={colors.muted}>{label}</Text>
            <Text size={20} weight="display">{value}</Text>
        </View>
    );
}

/** Gravação que ainda só existe neste telemóvel. */
function Unsent({ activity }: { activity: Activity }) {
    const router = useRouter();
    const waiting = activity.status === 'pending' && !activity.error;

    return (
        <Touch onPress={() => router.push({ pathname: '/resumo/[id]', params: { id: activity.id } })}>
            <Card style={{ flexDirection: 'row', gap: 12, padding: 14, alignItems: 'center' }}>
                <Icon name="upload" color={activity.error ? colors.danger : colors.forest} />
                <View style={{ flex: 1, gap: 2 }}>
                    <Text weight="semibold" numberOfLines={1}>{activity.name}</Text>
                    <Text size={13} color={activity.error ? colors.danger : colors.muted}>
                        {km(activity.distance)} · {activity.error ?? (waiting ? 'segue quando houver rede' : 'por guardar: toca para acabar')}
                    </Text>
                </View>
                <Icon name="chevron" size={18} color={colors.muted} />
            </Card>
        </Touch>
    );
}
