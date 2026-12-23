import { useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { KeyboardAvoidingView, Platform, ScrollView, StyleSheet, TextInput, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { EntryBody, EntryHeader } from '@/components/entry-card';
import { Icon } from '@/components/icon';
import { SealButton } from '@/components/seal-button';
import { Avatar, Card, ErrorText, LinkRow, Notice, OfflineBanner, Text, Title, TopBar, Touch } from '@/components/ui';
import { api, errorMessage } from '@/lib/api';
import { ago } from '@/lib/format';
import { useMe } from '@/lib/session';
import { colors, fonts } from '@/lib/theme';
import type { Comment, Entry, Seals } from '@/lib/types';
import { useApi } from '@/lib/use-api';

export default function EntryScreen() {
    const { id } = useLocalSearchParams<{ id: string }>();
    const router = useRouter();
    const insets = useSafeAreaInsets();
    const me = useMe();
    const { data, error, stale, reload, setData } = useApi<{ data: Entry }>(`entries/${encodeURIComponent(id)}`);
    const [draft, setDraft] = useState('');
    const [sending, setSending] = useState(false);
    const [sendError, setSendError] = useState<string | null>(null);
    const entry = data?.data;

    const change = (update: (entry: Entry) => Entry) => setData((d) => ({ data: update(d.data) }));

    const send = async () => {
        setSending(true);
        setSendError(null);
        try {
            await api(`entries/${id}/comments`, { method: 'POST', body: { body: draft.trim() } });
            setDraft('');
            await reload();
        } catch (e) {
            setSendError(errorMessage(e));
        }
        setSending(false);
    };

    const remove = async (comment: Comment) => {
        setSendError(null);
        try {
            await api(`comments/${comment.id}`, { method: 'DELETE' });
            change((e) => ({ ...e, comments: e.comments.filter((c) => c.id !== comment.id) }));
        } catch (e) {
            setSendError(errorMessage(e));
        }
    };

    return (
        <KeyboardAvoidingView style={{ flex: 1 }} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
            <TopBar title="Publicação" />
            {!entry ? <Notice loading={!error} text={error} onRetry={() => void reload()} /> : (
                <>
                    <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ paddingBottom: 24, gap: 12 }}>
                        <View style={{ paddingHorizontal: 16 }}><OfflineBanner visible={stale} /></View>
                        <View>
                            <EntryHeader entry={entry} />
                            <EntryBody entry={entry} large />
                        </View>
                        <View style={{ paddingHorizontal: 14 }}>
                            <View style={{ flexDirection: 'row', alignItems: 'center', gap: 10 }}>
                                <SealButton path={`entries/${entry.id}`} seals={entry.seals} canSeal={entry.can_seal} size={30}
                                    onChange={(seals) => change((e) => ({ ...e, seals }))} />
                                <Text size={13} color={colors.muted} style={{ flex: 1 }}>{sealedBy(entry.seals)}</Text>
                            </View>
                            {(entry.itinerary || entry.track) && (
                                <Card style={{ marginTop: 8 }}>
                                    {entry.track && <LinkRow icon="map" title={entry.track.name} detail="Ver o trilho" last={!entry.itinerary}
                                        onPress={() => router.push({ pathname: '/trilho/[id]', params: { id: entry.track!.id } })} />}
                                    {entry.itinerary && <LinkRow icon="pin" title={entry.itinerary.name} detail={entry.leg_label ?? 'Ver a rota'} last
                                        onPress={() => router.push({ pathname: '/rota/[slug]', params: { slug: entry.itinerary!.slug } })} />}
                                </Card>
                            )}
                        </View>
                        <View style={{ paddingHorizontal: 16, gap: 10 }}>
                            <Title size={18}>Comentários</Title>
                            {entry.comments.map((comment) => (
                                <CommentRow key={comment.id} comment={comment} mine={comment.user.id === me.id} onDelete={() => void remove(comment)}
                                    onSeals={(seals) => change((e) => ({ ...e, comments: e.comments.map((c) => (c.id === comment.id ? { ...c, seals } : c)) }))} />
                            ))}
                            {entry.comments.length === 0 && <Text size={14} color={colors.muted}>Ainda ninguém comentou.</Text>}
                        </View>
                    </ScrollView>
                    {entry.can_interact && (
                        <View style={[styles.bottom, { paddingBottom: insets.bottom + 10 }]}>
                            <ErrorText>{sendError}</ErrorText>
                            <View style={{ flexDirection: 'row', gap: 8, alignItems: 'flex-end' }}>
                                <TextInput accessibilityLabel="Escrever um comentário" placeholder="Escreve um comentário" placeholderTextColor="#5F6B64"
                                    value={draft} onChangeText={setDraft} multiline maxLength={2000} style={styles.input} />
                                <Touch accessibilityLabel="Enviar comentário" disabled={sending || !draft.trim()} onPress={() => void send()} style={styles.send}>
                                    <Icon name="send" color="#FFFFFF" />
                                </Touch>
                            </View>
                        </View>
                    )}
                </>
            )}
        </KeyboardAvoidingView>
    );
}

function sealedBy({ count, recent }: Seals): string {
    if (count === 0) {
        return 'Ainda sem carimbos';
    }

    const names = recent.slice(0, 2);
    const rest = count - names.length;
    if (names.length === 0) {
        return '';
    }

    return `Carimbado por ${names.join(rest > 0 ? ', ' : ' e ')}${rest > 0 ? ` e mais ${rest}` : ''}`;
}

function CommentRow({ comment, mine, onSeals, onDelete }: { comment: Comment; mine: boolean; onSeals: (seals: Seals) => void; onDelete: () => void }) {
    const [confirming, setConfirming] = useState(false);

    return (
        <View style={{ flexDirection: 'row', gap: 10 }}>
            <Avatar name={comment.user.name} mine={mine} size={34} />
            <Card style={{ flex: 1, paddingHorizontal: 12, paddingTop: 10, gap: 3 }}>
                <Text size={13} color={colors.muted}><Text size={13} weight="bold">{comment.user.name}</Text> · {ago(comment.created_at)}</Text>
                <Text style={{ lineHeight: 21 }}>{comment.body}</Text>
                <View style={{ flexDirection: 'row', justifyContent: 'space-between' }}>
                    <SealButton path={`comments/${comment.id}`} seals={comment.seals} canSeal={comment.can_seal} onChange={onSeals} size={20} />
                    {comment.can_delete && (
                        <Touch onPress={() => (confirming ? onDelete() : setConfirming(true))} style={{ minHeight: 44, justifyContent: 'center' }}>
                            <Text size={13} weight="semibold" color={confirming ? colors.danger : colors.muted}>{confirming ? 'Confirmar: apagar' : 'Apagar'}</Text>
                        </Touch>
                    )}
                </View>
            </Card>
        </View>
    );
}

const styles = StyleSheet.create({
    bottom: { backgroundColor: colors.surface, borderTopWidth: 1, borderTopColor: colors.line, paddingHorizontal: 12, paddingTop: 10, gap: 6 },
    input: {
        flex: 1, minHeight: 48, maxHeight: 130, borderRadius: 24, borderWidth: 1, borderColor: colors.border, backgroundColor: colors.background,
        paddingHorizontal: 16, paddingVertical: 13, fontFamily: fonts.regular, fontSize: 15, color: colors.ink,
    },
    send: { width: 48, height: 48, borderRadius: 24, backgroundColor: colors.forest, alignItems: 'center', justifyContent: 'center' },
});
