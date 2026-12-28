import { useLocalSearchParams, useRouter } from 'expo-router';
import { useMemo } from 'react';
import { View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { Map } from '@/components/map';
import { PoiSheet } from '@/components/poi-sheet';
import { BackButton, Notice } from '@/components/ui';
import { colors, poiColor } from '@/lib/theme';
import type { LngLat, PoiDetail } from '@/lib/types';
import { useApi } from '@/lib/use-api';

/** Um sítio encontrado em Explorar: onde fica e a ficha. */
export default function Place() {
    const { id } = useLocalSearchParams<{ id: string }>();
    const router = useRouter();
    const insets = useSafeAreaInsets();
    const { data, error, reload } = useApi<PoiDetail>(`pois/${encodeURIComponent(id)}`);
    const place = data?.data;
    const target = useMemo(() => (place
        ? { key: `place-${place.id}`, center: [place.lon, place.lat] satisfies LngLat as LngLat, zoom: 14 } : null), [place]);

    if (!place) {
        return (
            <View style={{ flex: 1, paddingTop: insets.top + 8 }}>
                <View style={{ paddingHorizontal: 12 }}><BackButton /></View>
                <Notice loading={!error} text={error} onRetry={() => void reload()} />
            </View>
        );
    }

    const { category } = place;

    return (
        <View style={{ flex: 1, backgroundColor: colors.surface }}>
            <View style={{ height: 300 }}>
                <Map target={target} points={[{ id: place.id, lngLat: [place.lon, place.lat], color: poiColor(category.group, category.slug), selected: true }]} />
            </View>
            <View style={{ flex: 1, paddingTop: 16 }}>
                <PoiSheet onRoute={null} onClose={() => (router.canGoBack() ? router.back() : router.replace('/explorar'))} poi={{
                    id: place.id, name: place.name, category: category.slug, categoryName: category.name, group: category.group,
                    stamps: place.stamps, lngLat: [place.lon, place.lat], along: 0, detour: 0,
                }} />
            </View>
            <View style={{ position: 'absolute', top: insets.top + 4, left: 12 }}><BackButton floating /></View>
        </View>
    );
}
