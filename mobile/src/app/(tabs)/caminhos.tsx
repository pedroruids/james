import { useRouter } from 'expo-router';
import { useState } from 'react';
import { SectionList, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { AppHeader } from '@/components/app-header';
import { Icon } from '@/components/icon';
import { ListFooter } from '@/components/list-footer';
import { Card, OfflineBanner, Segmented, Text, Title, Touch } from '@/components/ui';
import { plural, wholeKm } from '@/lib/format';
import { colors } from '@/lib/theme';
import type { Caminho } from '@/lib/types';
import { useApi } from '@/lib/use-api';

export default function Caminhos() {
    const insets = useSafeAreaInsets();
    const router = useRouter();
    const [mode, setMode] = useState<'foot' | 'bike'>('foot');
    const state = useApi<{ data: Caminho[] }>('caminhos');
    const list = (state.data?.data ?? []).flatMap((caminho) => {
        const plan = caminho.modes.find((m) => m.mode === mode);

        return plan ? [{ caminho, plan }] : [];
    });
    const sections = [
        { title: 'Caminhos de Santiago', data: list.filter(({ caminho }) => caminho.kind !== 'gr') },
        { title: 'Grandes Rotas', data: list.filter(({ caminho }) => caminho.kind === 'gr') },
    ].filter((section) => section.data.length > 0);

    return (
        <SectionList
            style={{ flex: 1 }}
            contentContainerStyle={{ paddingTop: insets.top + 10, paddingHorizontal: 16, paddingBottom: 44, gap: 10 }}
            sections={sections}
            stickySectionHeadersEnabled={false}
            renderSectionHeader={({ section }) => <Title size={19}>{section.title}</Title>}
            keyExtractor={({ caminho }) => caminho.slug}
            refreshing={false}
            onRefresh={() => void state.reload()}
            ListHeaderComponent={
                <View style={{ gap: 12, marginBottom: 4 }}>
                    <AppHeader />
                    <View style={{ gap: 4 }}>
                        <Title>Caminhos e GR</Title>
                        <Text color={colors.muted} style={{ lineHeight: 21 }}>Livres para todos. Escolhe um e vê as etapas, os sítios e os avisos.</Text>
                    </View>
                    <Segmented label="Como vais" value={mode} onChange={setMode} options={[{ value: 'foot', label: 'A pé' }, { value: 'bike', label: 'De bicicleta' }]} />
                    <OfflineBanner visible={state.stale} />
                </View>
            }
            renderItem={({ item: { caminho, plan } }) => (
                <Touch onPress={() => router.push({ pathname: '/rota/[slug]', params: { slug: plan.plan } })}>
                    <Card style={{ flexDirection: 'row', gap: 12, padding: 14, alignItems: 'center' }}>
                        <View style={{ width: 44, height: 44, borderRadius: 12, backgroundColor: '#FBE7A6', alignItems: 'center', justifyContent: 'center' }}>
                            <Icon name="arrow" color={colors.ink} />
                        </View>
                        <View style={{ flex: 1, gap: 2 }}>
                            <Text size={16} weight="semibold" style={{ lineHeight: 21 }}>{caminho.name}</Text>
                            <Text size={13} color={colors.muted}>Desde {caminho.starts_at} · {plural(plan.stages, 'dia', 'dias')} · {wholeKm(plan.distance_m)}</Text>
                        </View>
                        <Icon name="chevron" size={18} color={colors.muted} />
                    </Card>
                </Touch>
            )}
            ListFooterComponent={<ListFooter list={{ ...state, data: state.data ? list : null, loadMore: () => undefined, loadingMore: false, hasMore: false }}
                empty="Ainda não há percursos para fazer assim." />}
        />
    );
}
