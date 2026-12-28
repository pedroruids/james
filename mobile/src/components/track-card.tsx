import { useRouter } from 'expo-router';
import { View } from 'react-native';

import { climb, km, plural } from '@/lib/format';
import { activityColor, colors } from '@/lib/theme';
import type { Itinerary, Track } from '@/lib/types';

import { Icon } from './icon';
import { TrackShape } from './track-shape';
import { Card, Label, Text, Touch } from './ui';

export function TrackCard({ track }: { track: Track }) {
    const router = useRouter();
    const color = activityColor(track.activity_type);

    return (
        <Touch onPress={() => router.push({ pathname: '/trilho/[id]', params: { id: track.id } })}>
            <Card style={{ flexDirection: 'row', gap: 12, padding: 12, alignItems: 'center' }}>
                <TrackShape line={track.geometry?.coordinates} color={color} />
                <View style={{ flex: 1, gap: 4 }}>
                    <Label color={color}>{track.activity_label}</Label>
                    <Text weight="semibold" numberOfLines={2} style={{ lineHeight: 19 }}>{track.name}</Text>
                    <Text size={13} color={colors.muted}>{km(track.distance_m)} · {climb(track.elevation_gain_m)}</Text>
                    <Text size={12} color={colors.muted} numberOfLines={1}>
                        {track.made_for
                            ? `${track.made_for.day ? `Dia ${track.made_for.day} de ` : ''}${track.made_for.name}`
                            : track.visibility === 'private' ? 'Só para ti' : `por ${track.user?.name ?? 'james'}`}
                        {track.seals_count ? ` · ${plural(track.seals_count, 'carimbo', 'carimbos')}` : ''}
                    </Text>
                </View>
            </Card>
        </Touch>
    );
}

const VISIBILITY = {
    public: { icon: 'globe', label: 'Pública' },
    unlisted: { icon: 'link', label: 'Por link' },
    private: { icon: 'lock', label: 'Privada' },
} as const;

export function ItineraryCard({ itinerary }: { itinerary: Itinerary }) {
    const router = useRouter();
    const visibility = VISIBILITY[itinerary.visibility];

    return (
        <Touch onPress={() => router.push({ pathname: '/rota/[slug]', params: { slug: itinerary.slug } })}>
            <Card style={{ flexDirection: 'row', gap: 12, padding: 14, alignItems: 'center' }}>
                <View style={{ width: 48, height: 48, borderRadius: 12, backgroundColor: colors.chip, alignItems: 'center', justifyContent: 'center' }}>
                    <Text size={18} weight="display" color={colors.forest}>{itinerary.stages_count}</Text>
                    <Text size={10} color={colors.muted}>{itinerary.stages_count === 1 ? 'dia' : 'dias'}</Text>
                </View>
                <View style={{ flex: 1, gap: 2 }}>
                    <Text weight="semibold" numberOfLines={2} style={{ lineHeight: 19 }}>{itinerary.name}</Text>
                    <Text size={13} color={colors.muted}>
                        {km(itinerary.distance_m)} · {itinerary.activity_label}
                        {itinerary.optional_count > 0 ? ` · ${plural(itinerary.optional_count, 'variante', 'variantes')}` : ''}
                    </Text>
                    <View style={{ flexDirection: 'row', alignItems: 'center', gap: 4 }}>
                        <Icon name={visibility.icon} size={14} color={colors.muted} />
                        <Text size={13} color={colors.muted} numberOfLines={1}>
                            {visibility.label}{itinerary.user ? ` · ${itinerary.user.name}` : ''}
                        </Text>
                    </View>
                </View>
            </Card>
        </Touch>
    );
}
