import { useRouter } from 'expo-router';
import { useEffect, useState } from 'react';
import { FlatList, ScrollView, StyleSheet, TextInput, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { Icon } from '@/components/icon';
import { ListFooter } from '@/components/list-footer';
import { ItineraryCard, TrackCard } from '@/components/track-card';
import { Button, Chip, Label, OfflineBanner, Text, Title, Touch } from '@/components/ui';
import { useFollow } from '@/lib/follow';
import { climb, km } from '@/lib/format';
import { colors, fonts } from '@/lib/theme';
import type { Itinerary, Track } from '@/lib/types';
import { usePages } from '@/lib/use-api';

const FILTERS = [
    { key: 'all', label: 'Tudo', activity: '' },
    { key: 'routes', label: 'Rotas', activity: '' },
    { key: 'foot', label: 'A pé', activity: 'hiking,walking,pilgrimage,running' },
    { key: 'mtb', label: 'BTT e gravel', activity: 'mtb,gravel' },
    { key: 'road', label: 'Estrada', activity: 'road' },
] as const;

const SORTS = [
    { key: 'recent', label: 'Mais recentes' },
    { key: 'shortest', label: 'Mais curtos' },
    { key: 'longest', label: 'Mais longos' },
] as const;

export default function Explore() {
    const insets = useSafeAreaInsets();
    const [text, setText] = useState('');
    const [query, setQuery] = useState('');
    const [filter, setFilter] = useState<(typeof FILTERS)[number]['key']>('all');
    const [sort, setSort] = useState(0);

    useEffect(() => {
        const timer = setTimeout(() => setQuery(text.trim()), 350);

        return () => clearTimeout(timer);
    }, [text]);

    const q = query ? `&q=${encodeURIComponent(query)}` : '';
    const activity = FILTERS.find((f) => f.key === filter)!.activity;
    const itineraries = usePages<Itinerary>(`itineraries?${q.slice(1)}`);
    const tracks = usePages<Track>(`tracks?per_page=20&sort=${SORTS[sort].key}${activity && `&activity=${activity}`}${q}`);

    const onlyRoutes = filter === 'routes';
    const list = onlyRoutes ? itineraries : tracks;
    const routes = itineraries.data ?? [];
    const shownRoutes = onlyRoutes ? routes : filter === 'all' ? routes.slice(0, 3) : [];

    return (
        <FlatList
            style={{ flex: 1 }}
            contentContainerStyle={{ paddingTop: insets.top + 14, paddingHorizontal: 16, paddingBottom: 44, gap: 12 }}
            keyboardShouldPersistTaps="handled"
            data={onlyRoutes ? [] : (tracks.data ?? [])}
            keyExtractor={(track) => String(track.id)}
            renderItem={({ item }) => <TrackCard track={item} />}
            refreshing={false}
            onRefresh={() => void Promise.all([itineraries.reload(), tracks.reload()])}
            onEndReached={list.loadMore}
            onEndReachedThreshold={0.6}
            ListHeaderComponent={
                <View style={{ gap: 12 }}>
                    <Title>Explorar</Title>
                    <View style={styles.search}>
                        <Icon name="search" size={20} color={colors.muted} />
                        <TextInput value={text} onChangeText={setText} placeholder="Procurar trilho ou Caminho" placeholderTextColor="#5F6B64"
                            accessibilityLabel="Procurar trilho ou Caminho" returnKeyType="search" autoCorrect={false} style={styles.input} />
                    </View>
                    <ScrollView horizontal showsHorizontalScrollIndicator={false} style={{ marginHorizontal: -16 }}
                        contentContainerStyle={{ gap: 8, paddingHorizontal: 16 }} keyboardShouldPersistTaps="handled">
                        {FILTERS.map((f) => <Chip key={f.key} label={f.label} selected={filter === f.key} onPress={() => setFilter(f.key)} />)}
                    </ScrollView>
                    <OfflineBanner visible={list.stale} />
                    {!query && filter === 'all' && <CurrentStage />}
                    {shownRoutes.length > 0 && (
                        <>
                            <Title size={19}>Rotas</Title>
                            {shownRoutes.map((itinerary) => <ItineraryCard key={itinerary.id} itinerary={itinerary} />)}
                            {!onlyRoutes && (routes.length > 3 || itineraries.hasMore) && <Button title="Ver todas as rotas" kind="outline" small onPress={() => setFilter('routes')} />}
                        </>
                    )}
                    {!onlyRoutes && (
                        <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }}>
                            <Title size={19}>Trilhos</Title>
                            <Touch onPress={() => setSort((sort + 1) % SORTS.length)} accessibilityLabel={`Ordem: ${SORTS[sort].label}. Tocar para mudar`}
                                style={{ flexDirection: 'row', gap: 5, alignItems: 'center', minHeight: 44 }}>
                                <Text size={14} weight="semibold" color={colors.forest}>{SORTS[sort].label}</Text>
                                <Icon name="sort" size={16} color={colors.forest} />
                            </Touch>
                        </View>
                    )}
                </View>
            }
            ListFooterComponent={<ListFooter list={list} empty={query ? `Nada encontrado para “${query}”.` : 'Ainda não há nada aqui.'} />}
        />
    );
}

/** O trilho ou a etapa escolhida para seguir. */
function CurrentStage() {
    const router = useRouter();
    const follow = useFollow();
    if (!follow) {
        return null;
    }

    return (
        <View style={{ backgroundColor: colors.forest, borderRadius: 20, padding: 16, gap: 6 }}>
            <Label color={colors.onForest}>{follow.context ?? 'A seguir'}</Label>
            <Title size={22} color="#FFFFFF">{follow.name}</Title>
            <Text size={14} color="#FFFFFF">{km(follow.distance)} · {climb(follow.gain)}</Text>
            <Button title="Continuar" kind="outline" small style={{ alignSelf: 'flex-start', marginTop: 6 }} onPress={() => router.push('/preparar')} />
        </View>
    );
}

const styles = StyleSheet.create({
    search: {
        flexDirection: 'row', alignItems: 'center', gap: 10, backgroundColor: colors.surface, borderRadius: 14,
        borderWidth: 1, borderColor: colors.border, paddingHorizontal: 14, minHeight: 48,
    },
    input: { flex: 1, minHeight: 46, fontFamily: fonts.regular, fontSize: 16, color: colors.ink },
});
