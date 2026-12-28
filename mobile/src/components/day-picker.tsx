import { useState } from 'react';
import { View } from 'react-native';

import { km, plural } from '@/lib/format';
import { useSession } from '@/lib/session';
import { colors } from '@/lib/theme';
import type { Itinerary, ItineraryDetail } from '@/lib/types';
import { useApi, usePages } from '@/lib/use-api';
import type { RouteDay } from '@/recording/types';

import { Notice, Text, Touch } from './ui';

export type DayOption = RouteDay & { detail: string };

const same = (a: RouteDay | null, b: RouteDay | null) => a?.legId === b?.legId;

/** Onde fica guardado: um dia sugerido, outro dia de outra rota, ou nenhum. */
export function DayPicker({ options, value, onChange }: {
    options: DayOption[]; value: RouteDay | null; onChange: (day: RouteDay | null) => void;
}) {
    const [other, setOther] = useState(false);
    const elsewhere = value !== null && !options.some((o) => same(o, value));

    return (
        <View style={{ gap: 8 }}>
            {options.map((option) => (
                <Row key={option.legId} title={dayTitle(option)} detail={option.detail} selected={!other && same(option, value)}
                    onPress={() => {
                        setOther(false);
                        onChange(option);
                    }} />
            ))}
            {elsewhere && !other && <Row title={dayTitle(value)} detail={value.name} selected onPress={() => setOther(true)} />}
            <Row title={options.length > 0 || elsewhere ? 'Outro dia ou outra rota' : 'É um dia de uma rota minha'} detail="Escolhes na lista" selected={other}
                onPress={() => setOther(!other)} />
            {other && (
                <Routes value={value} onPick={(day) => {
                    setOther(false);
                    onChange(day);
                }} />
            )}
            <Row title="Nenhum, é um trilho solto" detail="Fica em Os meus" selected={!other && value === null} onPress={() => {
                setOther(false);
                onChange(null);
            }} />
        </View>
    );
}

export function dayTitle(day: RouteDay): string {
    return `${day.day === null ? day.name : `Dia ${day.day}`} de ${day.route}`;
}

function Row({ title, detail, selected, onPress }: { title: string; detail: string; selected: boolean; onPress: () => void }) {
    return (
        <Touch accessibilityRole="radio" accessibilityState={{ checked: selected }} onPress={onPress} style={{
            flexDirection: 'row', alignItems: 'center', gap: 12, padding: 12, borderRadius: 14, backgroundColor: colors.surface,
            borderWidth: 2, borderColor: selected ? colors.forest : colors.surface, minHeight: 60,
        }}>
            <View style={{
                width: 20, height: 20, borderRadius: 10, borderWidth: selected ? 6 : 2, borderColor: selected ? colors.forest : colors.border,
            }} />
            <View style={{ flex: 1, gap: 1 }}>
                <Text weight="semibold" style={{ lineHeight: 20 }}>{title}</Text>
                <Text size={13} color={colors.muted}>{detail}</Text>
            </View>
        </Touch>
    );
}

/** As rotas que faço e os dias da que escolher. */
function Routes({ value, onPick }: { value: RouteDay | null; onPick: (day: RouteDay) => void }) {
    const { user } = useSession();
    const list = usePages<Itinerary>('itineraries?mine=1');
    const [slug, setSlug] = useState<string | null>(null);
    const detail = useApi<ItineraryDetail>(slug && `itineraries/${encodeURIComponent(slug)}`);
    const routes = list.data ?? [];

    if (slug === null) {
        return (
            <View style={{ paddingLeft: 14, gap: 6 }}>
                {routes.map((r) => (
                    <Line key={r.id} title={r.name} detail={`${plural(r.stages_count, 'dia', 'dias')}${r.user && r.user.id !== user?.id ? ` · de ${r.user.name}` : ''}`}
                        onPress={() => setSlug(r.slug)} />
                ))}
                {routes.length === 0 && <Notice loading={list.loading} text={list.error ?? 'Ainda não tens rotas.'} />}
                {list.hasMore && <Line title="Ver mais" detail="" onPress={list.loadMore} />}
            </View>
        );
    }

    const route = detail.data;

    return (
        <View style={{ paddingLeft: 14, gap: 6 }}>
            <Line title="‹ Outra rota" detail="" onPress={() => setSlug(null)} />
            {!route && <Notice loading={detail.loading} text={detail.error} />}
            {route && !route.meta.can_start && <Notice text="Só acompanhas esta rota: quem a faz é que guarda os dias." />}
            {route?.meta.can_start && route.data.legs.filter((l) => l.day !== null).map((leg) => (
                <Line key={leg.id} title={`Dia ${leg.day}: ${leg.name}`} detail={km(leg.track.distance_m)} selected={leg.id === value?.legId}
                    onPress={() => onPick({ slug, route: route.data.name, legId: leg.id, day: leg.day, name: leg.name, activityType: route.data.activity_type })} />
            ))}
        </View>
    );
}

function Line({ title, detail, selected = false, onPress }: { title: string; detail: string; selected?: boolean; onPress: () => void }) {
    return (
        <Touch onPress={onPress} accessibilityState={{ selected }} style={{
            flexDirection: 'row', alignItems: 'center', gap: 10, minHeight: 46, paddingHorizontal: 12, paddingVertical: 8, borderRadius: 12,
            backgroundColor: selected ? '#E3F1E6' : colors.surface,
        }}>
            <Text size={14} weight="semibold" style={{ flex: 1, lineHeight: 19 }}>{title}</Text>
            {detail !== '' && <Text size={13} color={colors.muted}>{detail}</Text>}
        </Touch>
    );
}
