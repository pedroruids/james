import * as Linking from 'expo-linking';
import { Platform, ScrollView, View } from 'react-native';

import { shortDistance } from '@/lib/format';
import { colors, poiColor } from '@/lib/theme';
import type { PoiDetail } from '@/lib/types';
import { useApi } from '@/lib/use-api';

import { Button, IconButton, Label, Notice, Text, Title } from './ui';

export type NearbyPoi = {
    id: number; name: string; category: string; categoryName: string; group: string; stamps: boolean;
    lngLat: [number, number]; along: number; detour: number;
};

/** Ficha de um sítio. `onRoute` null: sem distâncias, por não se saber de onde. O nome e a categoria já se sabem; o resto vem da API. */
export function PoiSheet({ poi, onRoute, onClose }: { poi: NearbyPoi; onRoute: boolean | null; onClose: () => void }) {
    const { data, loading, error } = useApi<PoiDetail>(`pois/${poi.id}`);
    const detail = data?.data;
    const [lon, lat] = poi.lngLat;

    const takeMeThere = () => {
        const label = encodeURIComponent(poi.name);
        void Linking.openURL(Platform.select({
            ios: `https://maps.apple.com/?daddr=${lat},${lon}&q=${label}`,
            android: `geo:${lat},${lon}?q=${lat},${lon}(${label})`,
            default: `https://www.openstreetmap.org/?mlat=${lat}&mlon=${lon}#map=16/${lat}/${lon}`,
        }));
    };

    return (
        <View style={{ flex: 1 }}>
            <View style={{ flexDirection: 'row', paddingHorizontal: 16, gap: 8 }}>
                <View style={{ flex: 1, gap: 3 }}>
                    <Label color={poiColor(poi.group, poi.category)}>{poi.categoryName}</Label>
                    <Title size={21}>{poi.name}</Title>
                    <Text size={13} color={colors.muted}>
                        {onRoute === null ? '' : onRoute
                            ? `${shortDistance(poi.along)} pelo trilho${poi.detour > 50 ? `, a ${shortDistance(poi.detour)} dele` : ''}`
                            : `a ${shortDistance(poi.along)} em linha reta`}
                        {detail && detail.ratings.count > 0 && detail.ratings.average !== null
                            ? ` · ★ ${detail.ratings.average.toFixed(1).replace('.', ',')} (${detail.ratings.count})` : ''}
                    </Text>
                </View>
                <IconButton icon="close" label="Fechar a ficha" onPress={onClose} />
            </View>
            <ScrollView contentContainerStyle={{ paddingHorizontal: 16, paddingVertical: 12, gap: 10 }}>
                {(detail?.stamps ?? poi.stamps) && <Text size={14} weight="semibold" color={colors.variant}>Carimba a credencial</Text>}
                {detail?.opening_hours && <Fact label="Horário" value={detail.opening_hours} />}
                {detail?.address && <Fact label="Morada" value={detail.address} />}
                {detail?.description && <Text size={14} color={colors.text} style={{ lineHeight: 20 }}>{detail.description}</Text>}
                {!detail && (loading || error) && <Notice loading={loading} text={error} />}
            </ScrollView>
            <View style={{ flexDirection: 'row', gap: 8, paddingHorizontal: 16, paddingBottom: 34 }}>
                <Button title="Levar-me lá" small style={{ flex: 1 }} onPress={takeMeThere} />
                {detail?.phone && <Button title="Ligar" kind="outline" small onPress={() => void Linking.openURL(`tel:${detail.phone!.replace(/[^\d+]/g, '')}`)} />}
                {detail?.website && /^https?:\/\//i.test(detail.website) && <Button title="Site" kind="outline" small onPress={() => void Linking.openURL(detail.website!)} />}
            </View>
        </View>
    );
}

function Fact({ label, value }: { label: string; value: string }) {
    return (
        <View style={{ backgroundColor: colors.background, borderRadius: 12, padding: 10, gap: 2 }}>
            <Text size={12} color={colors.muted}>{label}</Text>
            <Text size={14} weight="semibold">{value}</Text>
        </View>
    );
}
