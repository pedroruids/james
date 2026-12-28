import { useRouter } from 'expo-router';
import { useState } from 'react';
import { View } from 'react-native';

import { km, plural } from '@/lib/format';
import { useSession } from '@/lib/session';
import { colors } from '@/lib/theme';
import { discardOutgoing, retryOutgoing, useOutbox } from '@/recording/outbox';
import { isMine, syncPending, useUnsent } from '@/recording/sync';

import { Icon } from './icon';
import { Button, Card, Text, Touch } from './ui';

/** O que ainda só existe neste telemóvel: gravações e publicações. */
export function UnsentList() {
    const router = useRouter();
    const { user, refresh } = useSession();
    const recordings = useUnsent().filter((a) => isMine(a, user?.id));
    const posts = useOutbox().filter((p) => p.userId === user?.id);
    const [syncing, setSyncing] = useState(false);
    const waiting = recordings.some((a) => a.status === 'pending' && !a.error) || posts.some((p) => !p.error);

    if (recordings.length + posts.length === 0) {
        return null;
    }

    const sync = async () => {
        setSyncing(true);
        await syncPending(user!.id);
        await refresh();
        setSyncing(false);
    };

    return (
        <View style={{ gap: 8 }}>
            {recordings.map((a) => (
                <Touch key={a.id} onPress={() => router.push({ pathname: '/resumo/[id]', params: { id: a.id } })}>
                    <Card style={{ flexDirection: 'row', gap: 12, padding: 14, alignItems: 'center', backgroundColor: '#FFF4C7' }}>
                        <Icon name="upload" color={a.error ? colors.danger : colors.forest} />
                        <View style={{ flex: 1, gap: 2 }}>
                            <Text weight="semibold" numberOfLines={1}>{a.name}, {km(a.distance)}</Text>
                            <Text size={13} color={a.error ? colors.danger : colors.text} style={{ lineHeight: 18 }}>
                                {a.error ?? (a.status === 'pending'
                                    ? 'Guardada no telemóvel. Envia-se sozinha quando houver rede.' : 'Por guardar: toca para acabar.')}
                            </Text>
                        </View>
                        <Icon name="chevron" size={18} color={colors.muted} />
                    </Card>
                </Touch>
            ))}
            {posts.length > 0 && posts.every((p) => !p.error) && (
                <Card style={{ padding: 14, backgroundColor: '#FFF4C7' }}>
                    <Text size={14}>{plural(posts.length, 'publicação', 'publicações')} à espera de rede para o feed.</Text>
                </Card>
            )}
            {posts.filter((p) => p.error).map((p) => (
                <Card key={p.ref} style={{ padding: 14, gap: 8, backgroundColor: '#FFF4C7' }}>
                    <Text size={14} weight="semibold">{p.kind === 'start' ? 'Aviso de que começaste' : p.title} · {p.route}</Text>
                    <Text size={13} color={colors.danger}>{p.error}</Text>
                    <View style={{ flexDirection: 'row', gap: 8 }}>
                        <Button title="Tentar outra vez" kind="outline" small onPress={() => {
                            retryOutgoing(p.ref);
                            void sync();
                        }} />
                        <Button title="Apagar" kind="danger" small onPress={() => discardOutgoing(p.ref)} />
                    </View>
                </Card>
            ))}
            {user && waiting && <Button title="Enviar agora" kind="outline" small loading={syncing} onPress={() => void sync()} />}
        </View>
    );
}
