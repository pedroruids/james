import * as Linking from 'expo-linking';
import { useFocusEffect, useRouter } from 'expo-router';
import { useCallback, useEffect, useRef, useState } from 'react';
import { FlatList, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { AppHeader } from '@/components/app-header';
import { ListFooter } from '@/components/list-footer';
import { Choice, Sheet } from '@/components/sheet';
import { SignInCard } from '@/components/sign-in-card';
import { ItineraryCard, TrackCard } from '@/components/track-card';
import { Button, OfflineBanner, Segmented, Title } from '@/components/ui';
import { UnsentList } from '@/components/unsent-list';
import { API_URL } from '@/lib/config';
import { useSession } from '@/lib/session';
import type { Itinerary, Track } from '@/lib/types';
import { usePages } from '@/lib/use-api';
import { useUnsent } from '@/recording/sync';

export default function Mine() {
    const { user } = useSession();
    const insets = useSafeAreaInsets();

    return user ? <Library key={user.id} userId={user.id} /> : (
        <View style={{ paddingTop: insets.top + 10, paddingHorizontal: 16, gap: 14 }}>
            <AppHeader />
            <Title>Os meus</Title>
            <UnsentList />
            <SignInCard text="Aqui ficam os teus trilhos e as tuas rotas, e o que partilharem contigo. Entra para os veres e para guardares o que gravaste." />
        </View>
    );
}

type Row = { key: string; heading: string } | { key: string; itinerary: Itinerary } | { key: string; track: Track };

function Library({ userId }: { userId: number }) {
    const insets = useSafeAreaInsets();
    const [tab, setTab] = useState<'routes' | 'tracks'>('routes');
    const [creating, setCreating] = useState(false);
    const itineraries = usePages<Itinerary>('itineraries?mine=1');
    const tracks = usePages<Track>('tracks?mine=1&per_page=20');
    const list = tab === 'routes' ? itineraries : tracks;
    const unsent = useUnsent().length;
    const reloadTracks = tracks.reload;
    const reloadRoutes = itineraries.reload;

    // Uma gravação que saiu da fila já é um trilho no servidor.
    const before = useRef(unsent);
    useEffect(() => {
        if (unsent < before.current) {
            void reloadTracks();
        }
        before.current = unsent;
    }, [unsent, reloadTracks]);

    const opened = useRef(false);
    useFocusEffect(useCallback(() => {
        if (opened.current) {
            void reloadTracks();
            void reloadRoutes();
        }
        opened.current = true;
    }, [reloadTracks, reloadRoutes]));

    const routes = itineraries.data ?? [];
    const own = routes.filter((r) => r.user?.id === userId);
    const shared = routes.filter((r) => r.user?.id !== userId);
    const rows: Row[] = tab === 'tracks'
        ? (tracks.data ?? []).map((track) => ({ key: `t${track.id}`, track }))
        : [
            ...own.map((itinerary) => ({ key: `r${itinerary.id}`, itinerary })),
            ...(shared.length > 0 ? [{ key: 'shared', heading: 'Partilhadas comigo' }] : []),
            ...shared.map((itinerary) => ({ key: `r${itinerary.id}`, itinerary })),
        ];

    return (
        <>
            <FlatList
                style={{ flex: 1 }}
                contentContainerStyle={{ paddingTop: insets.top + 10, paddingHorizontal: 16, paddingBottom: 44, gap: 10 }}
                data={rows}
                keyExtractor={(row) => row.key}
                renderItem={({ item }) => ('heading' in item ? <Title size={19} style={{ marginTop: 8 }}>{item.heading}</Title>
                    : 'track' in item ? <TrackCard track={item.track} /> : <ItineraryCard itinerary={item.itinerary} />)}
                refreshing={false}
                onRefresh={() => void Promise.all([itineraries.reload(), tracks.reload()])}
                onEndReached={list.loadMore}
                onEndReachedThreshold={0.6}
                ListHeaderComponent={
                    <View style={{ gap: 12, marginBottom: 4 }}>
                        <AppHeader />
                        <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' }}>
                            <Title>Os meus</Title>
                            <Button title="Criar" icon="plus" kind="outline" small onPress={() => setCreating(true)} />
                        </View>
                        <Segmented label="Rotas ou trilhos" value={tab} onChange={setTab}
                            options={[{ value: 'routes', label: 'Rotas' }, { value: 'tracks', label: 'Trilhos' }]} />
                        <OfflineBanner visible={list.stale} />
                        <UnsentList />
                    </View>
                }
                ListFooterComponent={<ListFooter list={list} empty={tab === 'routes'
                    ? 'Ainda não tens rotas. Escolhe um Caminho ou junta trilhos em Criar.' : 'Ainda não tens trilhos. Grava uma saída ou carrega um ficheiro em Criar.'} />}
            />
            <CreateSheet open={creating} onClose={() => setCreating(false)} />
        </>
    );
}

function CreateSheet({ open, onClose }: { open: boolean; onClose: () => void }) {
    const router = useRouter();
    const go = (then: () => void) => () => {
        onClose();
        then();
    };

    return (
        <Sheet open={open} title="O que queres criar?" onClose={onClose}>
            <Choice icon="file" title="Carregar um ficheiro" detail="GPX, FIT ou TCX" onPress={go(() => router.push('/juntar'))} />
            <Choice icon="arrow" title="Fazer um Caminho de Santiago" detail="Escolhes o Caminho e de onde a onde" onPress={go(() => router.navigate('/caminhos'))} />
            <Choice icon="route" title="Juntar trilhos numa rota" detail="Teus ou públicos, um por dia. Abre no site" onPress={go(() => void Linking.openURL(`${API_URL}/rotas/criar`))} />
            <Choice icon="map" title="Desenhar no mapa" detail="Abre no site, é mais fácil num ecrã grande" onPress={go(() => void Linking.openURL(`${API_URL}/tracks/editor`))} />
        </Sheet>
    );
}
