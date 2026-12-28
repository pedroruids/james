import { useRouter } from 'expo-router';
import { useEffect, useMemo, useState } from 'react';
import { FlatList, ScrollView, StyleSheet, TextInput, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { AppHeader } from '@/components/app-header';
import { Icon } from '@/components/icon';
import { ListFooter } from '@/components/list-footer';
import { Choice } from '@/components/sheet';
import { Map } from '@/components/map';
import type { MapTarget } from '@/components/map-types';
import { ItineraryCard, TrackCard } from '@/components/track-card';
import { Button, Card, Chip, Notice, OfflineBanner, Text, Title, Touch } from '@/components/ui';
import { mergeBounds } from '@/lib/geo';
import { wholeKm } from '@/lib/format';
import { activityColor, colors, fonts, poiColor } from '@/lib/theme';
import type { Caminho, Itinerary, PoiCollection, PoiFeature, Track } from '@/lib/types';
import { useApi, usePages } from '@/lib/use-api';

const FILTERS = [
    { key: 'all', label: 'Tudo' },
    { key: 'routes', label: 'Rotas' },
    { key: 'tracks', label: 'Trilhos' },
    { key: 'places', label: 'Sítios' },
] as const;

const ACTIVITIES = [
    { key: '', label: 'Todos' },
    { key: 'hiking,walking,pilgrimage,running', label: 'A pé' },
    { key: 'mtb,gravel', label: 'BTT e gravel' },
    { key: 'road', label: 'Estrada' },
] as const;

const SORTS = [
    { key: 'recent', label: 'Mais recentes' },
    { key: 'shortest', label: 'Mais curtos' },
    { key: 'longest', label: 'Mais longos' },
] as const;

export default function Explore() {
    const insets = useSafeAreaInsets();
    const router = useRouter();
    const [text, setText] = useState('');
    const [query, setQuery] = useState('');
    const [filter, setFilter] = useState<(typeof FILTERS)[number]['key']>('all');
    const [activity, setActivity] = useState<(typeof ACTIVITIES)[number]['key']>('');
    const [sort, setSort] = useState(0);

    useEffect(() => {
        const timer = setTimeout(() => setQuery(text.trim()), 350);

        return () => clearTimeout(timer);
    }, [text]);

    const q = query ? `&q=${encodeURIComponent(query)}` : '';
    const itineraries = usePages<Itinerary>(`itineraries?caminhos=0${q}`);
    const tracks = usePages<Track>(`tracks?caminhos=0&per_page=20&sort=${SORTS[sort].key}${filter === 'tracks' && activity ? `&activity=${activity}` : ''}${q}`);
    const places = useApi<PoiCollection>(query.length >= 2 && (filter === 'all' || filter === 'places') ? `pois?q=${encodeURIComponent(query)}` : null);

    // Sem pesquisa, os Caminhos estão no separador deles.
    const caminhos = useApi<{ data: Caminho[] }>(query ? 'caminhos' : null).data?.data ?? [];
    const shownCaminhos = filter === 'all' || filter === 'routes' ? caminhos.filter((c) => plain(`${c.name} ${c.starts_at}`).includes(plain(query))) : [];

    const showTracks = filter === 'all' || filter === 'tracks';
    const list = filter === 'routes' ? itineraries : tracks;
    const routes = itineraries.data ?? [];
    const shownRoutes = filter === 'routes' ? routes : filter === 'all' ? routes.slice(0, 3) : [];
    const found = places.data?.features ?? [];
    const shownPlaces = filter === 'places' ? found : filter === 'all' ? found.slice(0, 4) : [];
    const drawn = useMemo(() => (tracks.data ?? []).filter((t) => t.geometry), [tracks.data]);
    const target = useMemo<MapTarget | null>(() => {
        const bounds = mergeBounds(drawn.slice(0, 20).map((t) => t.bbox));

        return bounds ? { key: `tracks-${drawn[0].id}-${drawn.length}`, bounds } : null;
    }, [drawn]);

    return (
        <FlatList
            style={{ flex: 1 }}
            contentContainerStyle={{ paddingTop: insets.top + 10, paddingHorizontal: 16, paddingBottom: 44, gap: 12 }}
            keyboardShouldPersistTaps="handled"
            data={showTracks ? (tracks.data ?? []) : []}
            keyExtractor={(track) => String(track.id)}
            renderItem={({ item }) => <TrackCard track={item} />}
            refreshing={false}
            onRefresh={() => void Promise.all([itineraries.reload(), tracks.reload()])}
            onEndReached={filter === 'places' ? undefined : list.loadMore}
            onEndReachedThreshold={0.6}
            ListHeaderComponent={
                <View style={{ gap: 12 }}>
                    <AppHeader />
                    <Title>Explorar</Title>
                    <View style={styles.search}>
                        <Icon name="search" size={20} color={colors.muted} />
                        <TextInput value={text} onChangeText={setText} placeholder="Procurar trilho, rota ou sítio" placeholderTextColor="#5F6B64"
                            accessibilityLabel="Procurar trilho, rota ou sítio" returnKeyType="search" autoCorrect={false} style={styles.input} />
                    </View>
                    <ScrollView horizontal showsHorizontalScrollIndicator={false} style={{ marginHorizontal: -16 }}
                        contentContainerStyle={{ gap: 8, paddingHorizontal: 16 }} keyboardShouldPersistTaps="handled">
                        {FILTERS.map((f) => <Chip key={f.key} label={f.label} selected={filter === f.key} onPress={() => setFilter(f.key)} />)}
                    </ScrollView>
                    {!query && (
                        <View style={styles.map}>
                            <Map target={target} interactive={false} padding={{ top: 24, right: 24, bottom: 64, left: 24 }}
                                lines={drawn.map((t) => ({ id: String(t.id), coordinates: t.geometry!.coordinates, color: activityColor(t.activity_type), width: 3 }))} />
                            <View style={{ position: 'absolute', left: 10, bottom: 10 }}>
                                <Button title="À minha volta" icon="target" kind="go" small onPress={() => router.push('/perto')} />
                            </View>
                        </View>
                    )}
                    <OfflineBanner visible={list.stale} />
                    {shownCaminhos.length > 0 && (
                        <>
                            <Title size={19}>Caminhos de Santiago</Title>
                            {shownCaminhos.map((c) => c.modes[0] && (
                                <Choice key={c.id} icon="arrow" title={c.name} detail={`De ${c.starts_at} a ${c.ends_at}, ${wholeKm(c.modes[0].distance_m)}`}
                                    onPress={() => router.push({ pathname: '/rota/[slug]', params: { slug: c.modes[0].plan } })} />
                            ))}
                        </>
                    )}
                    {shownRoutes.length > 0 && (
                        <>
                            <Title size={19}>Rotas</Title>
                            {shownRoutes.map((itinerary) => <ItineraryCard key={itinerary.id} itinerary={itinerary} />)}
                            {filter === 'all' && (routes.length > 3 || itineraries.hasMore) && <Button title="Ver todas as rotas" kind="outline" small onPress={() => setFilter('routes')} />}
                        </>
                    )}
                    {shownPlaces.length > 0 && (
                        <>
                            <Title size={19}>Sítios</Title>
                            {shownPlaces.map((place) => <PlaceCard key={place.id} place={place} />)}
                        </>
                    )}
                    {filter === 'places' && shownPlaces.length === 0 && (
                        <Notice loading={places.loading} text={places.error ?? (query.length < 2
                            ? 'Escreve o nome de um sítio, ou carrega em "À minha volta".' : `Nenhum sítio para “${query}”.`)} />
                    )}
                    {filter === 'tracks' && (
                        <ScrollView horizontal showsHorizontalScrollIndicator={false} style={{ marginHorizontal: -16 }}
                            contentContainerStyle={{ gap: 8, paddingHorizontal: 16 }}>
                            {ACTIVITIES.map((a) => <Chip key={a.key} label={a.label} selected={activity === a.key} onPress={() => setActivity(a.key)} />)}
                        </ScrollView>
                    )}
                    {showTracks && (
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
            ListFooterComponent={filter === 'places' ? undefined
                : <ListFooter list={list} empty={query ? `${filter === 'routes' ? 'Nenhuma rota' : 'Nenhum trilho'} para “${query}”.` : 'Ainda não há nada aqui.'} />}
        />
    );
}

/** Para comparar sem ligar a acentos nem a maiúsculas. */
function plain(text: string): string {
    return text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
}

function PlaceCard({ place }: { place: PoiFeature }) {
    const router = useRouter();
    const { name, category, category_name, group, stamps } = place.properties;

    return (
        <Touch onPress={() => router.push({ pathname: '/sitio/[id]', params: { id: place.id } })}>
            <Card style={{ flexDirection: 'row', gap: 12, padding: 14, alignItems: 'center' }}>
                <Icon name="pin" color={poiColor(group, category)} />
                <View style={{ flex: 1, gap: 2 }}>
                    <Text weight="semibold" numberOfLines={2}>{name}</Text>
                    <Text size={13} color={colors.muted}>Sítio · {category_name}{stamps ? ' · carimba a credencial' : ''}</Text>
                </View>
                <Icon name="chevron" size={18} color={colors.muted} />
            </Card>
        </Touch>
    );
}

const styles = StyleSheet.create({
    map: { height: 210, borderRadius: 18, overflow: 'hidden', backgroundColor: colors.mapGround },
    search: {
        flexDirection: 'row', alignItems: 'center', gap: 10, backgroundColor: colors.surface, borderRadius: 14,
        borderWidth: 1, borderColor: colors.border, paddingHorizontal: 14, minHeight: 48,
    },
    input: { flex: 1, minHeight: 46, fontFamily: fonts.regular, fontSize: 16, color: colors.ink },
});
