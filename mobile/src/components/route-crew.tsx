import { useState } from 'react';
import { View } from 'react-native';

import { api, errorMessage } from '@/lib/api';
import { moment } from '@/lib/format';
import { colors } from '@/lib/theme';
import type { CrewMember } from '@/lib/types';

import { Avatar, Button, Card, ErrorText, Text } from './ui';

/** Quem faz a rota e quando cada um começou. O dono e os companheiros dizem aqui que partiram. */
export function RouteCrew({ slug, crew, userId, canStart, onChange }: {
    slug: string; crew: CrewMember[]; userId: number; canStart: boolean; onChange: () => void;
}) {
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const me = crew.find((m) => m.user.id === userId);

    const send = async (method: 'POST' | 'DELETE') => {
        setBusy(true);
        setError(null);
        try {
            await api(`itineraries/${encodeURIComponent(slug)}/start`, { method });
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
                    </View>
                </View>
            ))}
            {canStart && me && (me.started_at === null
                ? <Button title="Comecei a rota" kind="go" small loading={busy} onPress={() => void send('POST')} />
                : <Button title="Afinal não comecei" kind="outline" small loading={busy} onPress={() => void send('DELETE')} />)}
            <ErrorText>{error}</ErrorText>
        </Card>
    );
}
