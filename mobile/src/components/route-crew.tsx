import { useState } from 'react';
import { StyleSheet, TextInput, View } from 'react-native';

import { api, errorMessage } from '@/lib/api';
import { moment } from '@/lib/format';
import { colors, fonts } from '@/lib/theme';
import type { CrewMember } from '@/lib/types';

import { Sheet } from './sheet';
import { Avatar, Button, Card, ErrorText, Text } from './ui';

/** Quem faz a rota e quando cada um começou e terminou. O dono e os companheiros dizem aqui que partiram ou que pararam. */
export function RouteCrew({ slug, crew, userId, canStart, onChange }: {
    slug: string; crew: CrewMember[]; userId: number; canStart: boolean; onChange: () => void;
}) {
    const [busy, setBusy] = useState(false);
    const [ending, setEnding] = useState(false);
    const [reason, setReason] = useState('');
    const [error, setError] = useState<string | null>(null);
    const me = crew.find((m) => m.user.id === userId);

    const send = async (what: 'start' | 'end', method: 'POST' | 'DELETE', body?: { reason: string }) => {
        setBusy(true);
        setError(null);
        try {
            await api(`itineraries/${encodeURIComponent(slug)}/${what}`, { method, body });
            setEnding(false);
            onChange();
        } catch (e) {
            setError(errorMessage(e));
        }
        setBusy(false);
    };

    return (
        <Card style={{ padding: 14, gap: 10 }}>
            <Text size={14} weight="bold">Quem faz a rota</Text>
            {crew.map((member) => (
                <View key={member.user.id} style={{ flexDirection: 'row', alignItems: 'center', gap: 10 }}>
                    <Avatar name={member.user.name} mine={member.user.id === userId} />
                    <View style={{ flex: 1 }}>
                        <Text size={14} weight="semibold" numberOfLines={1}>{member.user.name}</Text>
                        <Text size={13} color={colors.muted}>{member.started_at ? `Começou a ${moment(member.started_at)}` : 'Ainda não começou'}</Text>
                        {member.ended_at && <Text size={13} color={colors.muted}>Terminou a {moment(member.ended_at)}</Text>}
                    </View>
                </View>
            ))}
            {canStart && me && me.started_at === null && (
                <Button title="Comecei a rota" kind="go" small loading={busy} onPress={() => void send('start', 'POST')} />
            )}
            {canStart && me && me.started_at !== null && !me.ended_at && (
                <>
                    <Button title="Terminar a rota" kind="outline" small disabled={busy} onPress={() => setEnding(true)} />
                    <Button title="Afinal não comecei" kind="outline" small loading={busy} onPress={() => void send('start', 'DELETE')} />
                </>
            )}
            {canStart && me && me.ended_at && (
                <Button title="Afinal continuo" kind="outline" small loading={busy} onPress={() => void send('end', 'DELETE')} />
            )}
            {!ending && <ErrorText>{error}</ErrorText>}
            <Sheet open={ending} title="Terminar a rota" onClose={() => setEnding(false)}>
                <Text style={{ lineHeight: 21 }}>Podes terminar em qualquer dia, mesmo com etapas por fazer. Não se apaga nada: ficam os dias feitos, os trilhos e o feed.</Text>
                <TextInput accessibilityLabel="Motivo, opcional" placeholder="Queres dizer porquê? (opcional)" placeholderTextColor="#5F6B64" multiline maxLength={1000}
                    value={reason} onChangeText={setReason} style={styles.input} />
                <Text size={13} color={colors.muted}>Aparece no feed e nos avisos do dono e dos convidados. Mais ninguém vê.</Text>
                <ErrorText>{error}</ErrorText>
                <Button title="Terminar a rota" loading={busy} onPress={() => void send('end', 'POST', { reason })} />
            </Sheet>
        </Card>
    );
}

const styles = StyleSheet.create({
    input: {
        borderWidth: 1, borderColor: colors.border, borderRadius: 14, backgroundColor: colors.surface, minHeight: 88,
        paddingHorizontal: 14, paddingVertical: 12, fontFamily: fonts.regular, fontSize: 16, color: colors.ink, textAlignVertical: 'top',
    },
});
