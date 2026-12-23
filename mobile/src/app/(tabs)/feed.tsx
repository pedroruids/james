import { useRouter } from 'expo-router';
import { useState } from 'react';
import { FlatList, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { EntryCard } from '@/components/entry-card';
import { ListFooter } from '@/components/list-footer';
import { Logo } from '@/components/logo';
import { IconButton, OfflineBanner, Segmented, Text, Title } from '@/components/ui';
import { useMe } from '@/lib/session';
import { colors } from '@/lib/theme';
import type { Entry } from '@/lib/types';
import { usePages } from '@/lib/use-api';

type Source = 'all' | 'mine' | 'shared' | 'public';

export default function Feed() {
    const insets = useSafeAreaInsets();
    const router = useRouter();
    const me = useMe();
    const [source, setSource] = useState<Source>('all');
    const list = usePages<Entry>(`feed${source === 'all' ? '' : `?source=${source}`}`);

    return (
        <FlatList
            style={{ flex: 1 }}
            contentContainerStyle={{ paddingTop: insets.top + 12, paddingHorizontal: 16, paddingBottom: 44, gap: 12 }}
            data={list.data ?? []}
            keyExtractor={(entry) => String(entry.id)}
            renderItem={({ item }) => (
                <EntryCard entry={item} onSeals={(seals) => list.setData((entries) => entries.map((e) => (e.id === item.id ? { ...e, seals } : e)))} />
            )}
            refreshing={false}
            onRefresh={() => void list.reload()}
            onEndReached={list.loadMore}
            onEndReachedThreshold={0.6}
            ListHeaderComponent={
                <View style={{ gap: 12 }}>
                    <View style={{ flexDirection: 'row', alignItems: 'center', gap: 10 }}>
                        <Logo size={32} />
                        <View style={{ flex: 1 }}><Title>Feed</Title></View>
                        <View>
                            <IconButton icon="bell" label={`Avisos, ${me.unread_notifications} por ler`} onPress={() => router.push('/avisos')} />
                            {me.unread_notifications > 0 && (
                                <View pointerEvents="none" style={{
                                    position: 'absolute', top: 3, right: 1, minWidth: 18, height: 18, borderRadius: 9, paddingHorizontal: 4,
                                    backgroundColor: colors.variant, alignItems: 'center', justifyContent: 'center',
                                }}>
                                    <Text size={11} weight="bold" color="#FFFFFF">{Math.min(99, me.unread_notifications)}</Text>
                                </View>
                            )}
                        </View>
                    </View>
                    <Segmented label="De quem" value={source} onChange={setSource} options={[
                        { value: 'all', label: 'Tudo' }, { value: 'mine', label: 'Meu' }, { value: 'shared', label: 'Partilhado' }, { value: 'public', label: 'Público' },
                    ]} />
                    <OfflineBanner visible={list.stale} />
                </View>
            }
            ListFooterComponent={<ListFooter list={list} empty="Ainda não há publicações aqui." />}
        />
    );
}
