import { useState } from 'react';
import { View } from 'react-native';

import { api, errorMessage } from '@/lib/api';
import { shareLink } from '@/lib/share';
import { colors } from '@/lib/theme';
import type { ItineraryDetail, MemberRole, RouteVisibility } from '@/lib/types';

import { RouteCrew } from './route-crew';
import { Choice, Sheet } from './sheet';
import { Avatar, Button, Card, ErrorText, Segmented, Text } from './ui';

const WHO: Record<RouteVisibility, { label: string; detail: string }> = {
    private: { label: 'Só nós', detail: 'Só tu e quem convidares.' },
    unlisted: { label: 'Com link', detail: 'Quem tiver o link vê a rota, mesmo sem conta. Não aparece nas listas.' },
    public: { label: 'Todos', detail: 'Aparece em Explorar e toda a gente a pode ver.' },
};

/** Quem faz a rota, quem acompanha e quem a pode ver. Só para quem está na rota. */
export function RoutePeople({ detail, userId, onChange, onVisibility }: {
    detail: ItineraryDetail; userId: number; onChange: () => void; onVisibility: (visibility: RouteVisibility) => void;
}) {
    const { data: route, meta } = detail;
    const [inviting, setInviting] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const path = `itineraries/${encodeURIComponent(route.slug)}`;
    const followers = (meta.members ?? []).filter((m) => m.role !== 'companion');

    const invite = async (role: MemberRole) => {
        setInviting(false);
        setError(null);
        try {
            const { data } = await api<{ data: { url: string } }>(`${path}/invites`, { method: 'POST', body: { role } });
            await shareLink(data.url, role === 'companion' ? `Vem fazer comigo a rota ${route.name}:` : `Acompanha a minha rota ${route.name}:`);
        } catch (e) {
            setError(errorMessage(e));
        }
    };

    const setVisibility = async (visibility: RouteVisibility) => {
        const before = route.visibility;
        setError(null);
        onVisibility(visibility);
        try {
            await api(path, { method: 'PATCH', body: { visibility } });
        } catch (e) {
            onVisibility(before);
            setError(errorMessage(e));
        }
    };

    return (
        <View style={{ gap: 12 }}>
            {meta.crew && <RouteCrew slug={route.slug} crew={meta.crew} userId={userId} canStart={meta.can_start && route.totals.stages > 0} onChange={onChange} />}
            <Card style={{ padding: 14, gap: 10 }}>
                <Text size={14} weight="bold">Quem acompanha</Text>
                {followers.map((m) => (
                    <View key={m.user.id} style={{ flexDirection: 'row', alignItems: 'center', gap: 10 }}>
                        <Avatar name={m.user.name} mine={m.user.id === userId} />
                        <View style={{ flex: 1 }}>
                            <Text size={14} weight="semibold" numberOfLines={1}>{m.user.name}</Text>
                            <Text size={13} color={colors.muted}>{m.role === 'editor' ? 'Vê e escreve no feed' : 'Vê o feed'}</Text>
                        </View>
                    </View>
                ))}
                {followers.length === 0 && <Text size={14} color={colors.muted}>Ainda ninguém.</Text>}
            </Card>
            {meta.can_edit && (
                <>
                    <Button title="Convidar" icon="plus" onPress={() => setInviting(true)} />
                    <Card style={{ padding: 14, gap: 10 }}>
                        <Text size={14} weight="bold">Quem pode ver a rota</Text>
                        <Segmented label="Quem pode ver" value={route.visibility} onChange={(v) => void setVisibility(v)}
                            options={(Object.keys(WHO) as RouteVisibility[]).map((value) => ({ value, label: WHO[value].label }))} />
                        <Text size={13} color={colors.muted} style={{ lineHeight: 19 }}>{WHO[route.visibility].detail}</Text>
                    </Card>
                </>
            )}
            <ErrorText>{error}</ErrorText>
            <Sheet open={inviting} title="Convidar para quê?" onClose={() => setInviting(false)}>
                <Choice main icon="route" title="Vem fazer a rota comigo" detail="Guarda os dias e escreve no feed" onPress={() => void invite('companion')} />
                <Choice icon="people" title="Acompanhar" detail="Vê o feed, comenta e carimba" onPress={() => void invite('viewer')} />
                <Text size={13} color={colors.muted}>Escolhes a quem mandar o convite, por mensagem ou email.</Text>
            </Sheet>
        </View>
    );
}
