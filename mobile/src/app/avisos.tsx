import { useRouter } from 'expo-router';
import { useEffect } from 'react';
import { FlatList, View } from 'react-native';

import { ListFooter } from '@/components/list-footer';
import { Avatar, OfflineBanner, Text, TopBar, Touch } from '@/components/ui';
import { api } from '@/lib/api';
import { ago, moment } from '@/lib/format';
import { useSession } from '@/lib/session';
import { colors } from '@/lib/theme';
import type { Notification } from '@/lib/types';
import { usePages } from '@/lib/use-api';

export default function Notifications() {
    const router = useRouter();
    const { refresh } = useSession();
    const list = usePages<Notification>('notifications');
    const fresh = !list.loading && !list.stale && list.error === null && (list.data?.some((n) => !n.read) ?? false);

    // Ao abrir, ficam lidos no servidor; aqui continuam destacados até sair.
    useEffect(() => {
        if (fresh) {
            void api('notifications/read', { method: 'POST' }).then(refresh).catch(() => undefined);
        }
    }, [fresh, refresh]);

    const open = (n: Notification) => {
        if (n.track) {
            router.push({ pathname: '/trilho/[id]', params: { id: n.track.id } });
        } else if (n.itinerary) {
            router.push({ pathname: '/rota/[slug]', params: { slug: n.itinerary.slug } });
        }
    };

    return (
        <View style={{ flex: 1 }}>
            <TopBar title="Avisos" />
            <FlatList
                data={list.data ?? []}
                keyExtractor={(n) => n.id}
                contentContainerStyle={{ paddingHorizontal: 16, paddingBottom: 32, gap: 8 }}
                refreshing={false}
                onRefresh={() => void list.reload()}
                onEndReached={list.loadMore}
                ListHeaderComponent={<OfflineBanner visible={list.stale} />}
                ListFooterComponent={<ListFooter list={list} empty="Ainda não tens avisos." />}
                renderItem={({ item }) => (
                    <Touch onPress={() => open(item)} style={{
                        flexDirection: 'row', gap: 12, backgroundColor: colors.surface, borderRadius: 14, padding: 12,
                        borderLeftWidth: 4, borderLeftColor: item.read ? colors.surface : colors.caminho,
                    }}>
                        <Avatar name={item.actor.name} />
                        <View style={{ flex: 1, gap: 2 }}>
                            <Text style={{ lineHeight: 21 }}><Text weight="bold">{item.actor.name}</Text> {action(item)}</Text>
                            {item.excerpt && (
                                <Text size={14} color={colors.text} numberOfLines={item.alerts ? 4 : 2}>{item.alerts ? item.excerpt : `“${item.excerpt}”`}</Text>
                            )}
                            <Text size={13} color={colors.muted}>
                                {[item.itinerary?.name ?? item.track?.name, ago(item.created_at)].filter(Boolean).join(' · ')}
                            </Text>
                        </View>
                    </Touch>
                )}
            />
        </View>
    );
}

function action(n: Notification): string {
    const title = n.title ? `«${n.title}»` : null;

    switch (n.kind) {
        case 'entry':
            if (n.alerts) {
                return `avisa: ${n.title}`;
            }
            if (n.ended_at) {
                return `terminou a rota a ${moment(n.ended_at)}`;
            }

            return title ? `publicou ${title}` : 'publicou na rota';
        case 'comment':
            return `comentou ${title ?? (n.track ? 'o trilho' : 'uma publicação')}`;
        case 'invite':
            return 'convidou-te para acompanhar uma rota';
        case 'companion':
            return 'convidou-te para fazer uma rota. Quando partires, confirma na rota';
        case 'start':
            return n.started_at ? `começou a rota a ${moment(n.started_at)}` : 'começou a rota';
        case 'joined':
            return 'entrou na tua rota';
        case 'booking':
            return `lembra-te de reservar ${title ?? 'onde dormir'}`;
        case 'seal':
            return `carimbou ${{ track: 'o teu trilho', itinerary: 'a tua rota', comment: 'o teu comentário', entry: title ?? 'a tua publicação' }[n.target ?? 'entry']}`;
    }
}
