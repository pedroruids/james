import { useRouter } from 'expo-router';
import { View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import type { Draft } from '@/lib/draft';
import { km } from '@/lib/format';
import { colors } from '@/lib/theme';
import type { ItineraryDetail } from '@/lib/types';
import { useApi } from '@/lib/use-api';
import { useNextRoute } from '@/lib/use-next-route';
import type { RouteDay } from '@/recording/types';

import { EntryFields } from './entry-fields';
import { Icon } from './icon';
import { Button, Card, Text, Title } from './ui';

/** "Como correu?": o que se conta no feed de um dia, e quem o vai ver. */
export function DayStory({ day, draft, onChange }: { day: RouteDay; draft: Draft; onChange: (draft: Draft) => void }) {
    const route = useApi<ItineraryDetail>(`itineraries/${encodeURIComponent(day.slug)}`).data?.data;
    const open = route && route.visibility !== 'private' && route.feed_visibility !== 'members';

    return (
        <View style={{ gap: 8 }}>
            <Title size={19}>Como correu?</Title>
            <EntryFields value={draft} onChange={onChange} placeholder="Escreve se quiseres. Fica no feed da rota." />
            {route && (
                <Text size={13} color={colors.muted}>
                    {open ? 'No feed, vê quem abrir a rota.' : 'No feed, só veem as pessoas que estão na rota contigo.'}
                </Text>
            )}
        </View>
    );
}

/** Depois de guardar: onde ficou e o que vem a seguir. */
export function DaySaved({ day, published, waiting }: { day: RouteDay; published: boolean; waiting: boolean }) {
    const router = useRouter();
    const insets = useSafeAreaInsets();
    const next = useNextRoute().data?.data ?? null;
    const tomorrow = !waiting && next?.phase === 'ongoing' && next.itinerary.slug === day.slug && next.leg.id !== day.legId ? next : null;

    return (
        <View style={{ flex: 1, justifyContent: 'center', padding: 20, paddingBottom: insets.bottom + 20, gap: 16 }}>
            <View style={{ alignItems: 'center', gap: 10 }}>
                <View style={{ width: 72, height: 72, borderRadius: 36, backgroundColor: '#E3F1E6', alignItems: 'center', justifyContent: 'center' }}>
                    <Icon name="check" size={38} color={colors.forest} strokeWidth={2.6} />
                </View>
                <Title size={25} style={{ textAlign: 'center' }}>
                    {waiting ? 'Guardado no telemóvel' : published ? 'Está no feed da rota' : `Dia ${day.day ?? ''} guardado`}
                </Title>
                <Text color={colors.muted} style={{ textAlign: 'center', lineHeight: 21 }}>
                    {waiting ? `Segue sozinho para ${day.route} quando houver rede.` : day.route}
                </Text>
            </View>
            {tomorrow && (
                <Card style={{ padding: 16, gap: 4 }}>
                    <Text size={13} color={colors.muted}>A seguir, dia {tomorrow.day}</Text>
                    <Text weight="bold">{tomorrow.leg.name}, {km(tomorrow.leg.distance_m)}</Text>
                    {tomorrow.sleep && <Text size={14} color={colors.muted}>Dormes em {tomorrow.sleep}</Text>}
                </Card>
            )}
            <Button title="Abrir a rota" onPress={() => {
                router.dismissTo('/');
                router.push({ pathname: '/rota/[slug]', params: { slug: day.slug } });
            }} />
            <Button title="Voltar ao Início" kind="plain" onPress={() => router.dismissTo('/')} />
        </View>
    );
}
