import { Image } from 'expo-image';
import { useRouter } from 'expo-router';
import { View } from 'react-native';

import { authHeaders } from '@/lib/api';
import { API_URL } from '@/lib/config';
import { entryKind } from '@/lib/entry';
import { ago, climb, km, moment } from '@/lib/format';
import { useSession } from '@/lib/session';
import { colors } from '@/lib/theme';
import type { Entry, Seals } from '@/lib/types';

import { Icon } from './icon';
import { SealButton } from './seal-button';
import { TrackShape } from './track-shape';
import { Avatar, Card, Text, Touch } from './ui';

/** Uma publicação no feed. Tocar abre a publicação, com os comentários. */
export function EntryCard({ entry, onSeals, inItinerary = false }: {
    entry: Entry; onSeals: (seals: Seals) => void; inItinerary?: boolean;
}) {
    const router = useRouter();
    const { user } = useSession();
    const open = () => router.push(user ? { pathname: '/publicacao/[id]', params: { id: entry.id } } : '/entrar');

    return (
        <Card>
            <EntryHeader entry={entry} inItinerary={inItinerary} />
            <Touch onPress={open} accessibilityLabel={`Abrir: ${entry.title ?? entryKind(entry).label}`}>
                <EntryBody entry={entry} />
            </Touch>
            <View style={{ flexDirection: 'row', alignItems: 'center', gap: 14, paddingHorizontal: 14, paddingVertical: 2 }}>
                <SealButton path={`entries/${entry.id}`} seals={entry.seals} canSeal={entry.can_seal} onChange={onSeals} />
                <Touch onPress={open} accessibilityLabel={`${entry.comments.length} comentários`}
                    style={{ flexDirection: 'row', alignItems: 'center', gap: 6, minHeight: 44, minWidth: 44 }}>
                    <Icon name="comment" size={21} color={colors.muted} />
                    <Text size={14} weight="bold" color={colors.muted}>{entry.comments.length || 'Comentar'}</Text>
                </Touch>
            </View>
        </Card>
    );
}

export function EntryHeader({ entry, inItinerary = false }: { entry: Entry; inItinerary?: boolean }) {
    const kind = entryKind(entry);
    const where = [
        inItinerary ? null : (entry.itinerary?.name ?? (entry.type === 'track' ? 'Trilho carregado' : null)),
        entry.leg_label,
    ].filter(Boolean).join(' · ');

    return (
        <View style={{ flexDirection: 'row', alignItems: 'center', gap: 10, paddingHorizontal: 14, paddingTop: 12, paddingBottom: 10 }}>
            <Avatar name={entry.user.name} mine={entry.source === 'mine'} />
            <View style={{ flex: 1 }}>
                <Text size={14} numberOfLines={1}>
                    <Text size={14} weight="bold">{entry.user.name}</Text>
                    <Text size={14} color={colors.muted}> · {ago(entry.created_at)}</Text>
                </Text>
                {where !== '' && <Text size={13} color={colors.muted} numberOfLines={1}>{where}</Text>}
            </View>
            <View style={{ backgroundColor: kind.background, borderRadius: 6, paddingHorizontal: 7, paddingVertical: 2 }}>
                <Text size={12} weight="bold" color={kind.color}>{kind.label}</Text>
            </View>
        </View>
    );
}

/** Sem conta, a foto de uma rota pública vem do site. */
function photoSource(id: number, url: string) {
    const headers = authHeaders();

    return headers.Authorization ? { uri: `${API_URL}/api/entries/${id}/photo`, headers } : { uri: url };
}

export function EntryBody({ entry, large = false }: { entry: Entry; large?: boolean }) {
    const { track } = entry;

    if (track) {
        return (
            <View style={{ flexDirection: 'row', alignItems: 'center', gap: 12, marginHorizontal: 14, marginBottom: 4 }}>
                <TrackShape line={track.geometry?.coordinates} />
                <View style={{ flex: 1, gap: 3 }}>
                    <Text size={16} weight="semibold" style={{ lineHeight: 21 }}>{track.name}</Text>
                    <Text size={13} color={colors.muted}>
                        {track.activity_label} · <Text size={13} weight="bold">{km(track.distance_m)}</Text> · {climb(track.elevation_gain_m)}
                    </Text>
                </View>
            </View>
        );
    }

    return (
        <>
            {entry.photo_url && (
                <Image source={photoSource(entry.id, entry.photo_url)}
                    accessibilityLabel={entry.title ?? 'Foto'} contentFit="cover" transition={150}
                    style={{ width: '100%', aspectRatio: large ? 4 / 3 : 16 / 9, backgroundColor: colors.mapGround }} />
            )}
            <View style={{ paddingHorizontal: 14, paddingTop: entry.photo_url ? 10 : 0, paddingBottom: 2, gap: 3 }}>
                {entry.title && <Text size={large ? 20 : 16} weight={large ? 'display' : 'semibold'} style={{ lineHeight: large ? 25 : 21 }}>{entry.title}</Text>}
                {entry.started_at && <Text size={14} color={colors.text}>Partiu a {moment(entry.started_at)}</Text>}
                {entry.ended_at && <Text size={14} color={colors.text}>Terminou a {moment(entry.ended_at)}</Text>}
                {entry.poi && <Text size={13} weight="medium" color={colors.variant}>{entry.poi.category}{entry.poi.status === 'pending' ? ' · à espera de aprovação' : ''}</Text>}
                {entry.body && <Text size={large ? 15 : 14} color={colors.text} numberOfLines={large ? undefined : 4} style={{ lineHeight: large ? 22 : 20 }}>{entry.body}</Text>}
            </View>
        </>
    );
}
