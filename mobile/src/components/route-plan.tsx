import * as Linking from 'expo-linking';
import { useState } from 'react';
import { StyleSheet, TextInput, View } from 'react-native';

import { api, errorMessage } from '@/lib/api';
import { dayOf, km, shortDistance } from '@/lib/format';
import { dateOfDay, departure, stagesOf } from '@/lib/route-day';
import { colors, fonts, poiColor } from '@/lib/theme';
import type { ItineraryDetail, Leg, Nearby, Stop, StopKind } from '@/lib/types';
import { useApi } from '@/lib/use-api';

import { Icon, type IconName } from './icon';
import { Sheet } from './sheet';
import { Button, Card, ErrorText, IconButton, Notice, Segmented, Text, Touch } from './ui';

const KINDS: Record<StopKind, { label: string; icon: IconName; group: string; ask: string }> = {
    sleep: { label: 'Dormir', icon: 'bed', group: 'dormir', ask: 'Onde dormes' },
    eat: { label: 'Comer', icon: 'food', group: 'comer', ask: 'Onde comes' },
    visit: { label: 'Ver', icon: 'pin', group: 'ver', ask: 'O que vais ver' },
};

/** Dormir e comer: as paragens de cada dia. Só para quem está na rota. */
export function RoutePlan({ detail, userId, onChange }: { detail: ItineraryDetail; userId: number; onChange: (stops: Stop[]) => void }) {
    const [adding, setAdding] = useState<{ leg: Leg; kind: StopKind } | null>(null);
    const [error, setError] = useState<string | null>(null);
    const stops = detail.meta.stops ?? [];
    const from = departure(detail, userId);
    const canEdit = detail.meta.can_edit;
    const path = `itineraries/${encodeURIComponent(detail.data.slug)}`;
    const loose = stops.filter((s) => s.leg_id === null);

    const change = async (request: () => Promise<{ data: Stop[] }>) => {
        setError(null);
        try {
            onChange((await request()).data);
        } catch (e) {
            setError(errorMessage(e));
        }
    };
    const isDone = (leg: Leg) => detail.meta.done.some((d) => d.leg_id === leg.id && d.done);
    const row = (stop: Stop) => (
        <StopRow key={stop.id} stop={stop} canEdit={canEdit}
            onBooking={(booking) => void change(() => api(`${path}/stops/${stop.id}`, { method: 'PATCH', body: { booking } }))}
            onRemove={() => void change(() => api(`${path}/stops/${stop.id}`, { method: 'DELETE' }))} />
    );

    return (
        <View style={{ gap: 12 }}>
            <ErrorText>{error}</ErrorText>
            {stagesOf(detail).map((leg) => {
                const mine = stops.filter((s) => s.leg_id === leg.id);
                const date = dateOfDay(from, leg.day);
                const sleeps = mine.some((s) => s.kind === 'sleep');

                return (
                    <Card key={leg.id} style={{ padding: 14, gap: 10 }}>
                        <View style={{ gap: 1 }}>
                            <Text size={13} color={colors.muted}>Dia {leg.day}{date ? `, ${dayOf(date)}` : ''}</Text>
                            <Text weight="bold">{leg.name}</Text>
                        </View>
                        {mine.map(row)}
                        {mine.length === 0 && !canEdit && <Text size={14} color={colors.muted}>Ainda sem sítios escolhidos.</Text>}
                        {canEdit && (
                            <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>
                                {!sleeps && !isDone(leg) && <Button title="Escolher onde dormir" icon="bed" kind="outline" small onPress={() => setAdding({ leg, kind: 'sleep' })} />}
                                <Button title={sleeps || isDone(leg) ? 'Juntar um sítio' : 'Comer ou ver'} icon="plus" kind="outline" small onPress={() => setAdding({ leg, kind: 'eat' })} />
                            </View>
                        )}
                    </Card>
                );
            })}
            {loose.length > 0 && (
                <Card style={{ padding: 14, gap: 10 }}>
                    <Text weight="bold">Sem dia</Text>
                    {loose.map(row)}
                </Card>
            )}
            {adding && (
                <AddStop key={`${adding.leg.id}-${adding.kind}`} path={path} leg={adding.leg} first={adding.kind} onClose={() => setAdding(null)}
                    onAdded={(list) => {
                        onChange(list);
                        setAdding(null);
                    }} />
            )}
        </View>
    );
}

function StopRow({ stop, canEdit, onBooking, onRemove }: {
    stop: Stop; canEdit: boolean; onBooking: (booking: Stop['booking']) => void; onRemove: () => void;
}) {
    const [open, setOpen] = useState(false);
    const kind = KINDS[stop.kind];
    const booking = stop.booking === 'done' ? 'reservado' : stop.booking === 'todo' ? 'por reservar' : null;
    const phone = stop.poi?.phone;
    const website = stop.poi?.website;

    return (
        <View style={{ gap: 8 }}>
            <Touch onPress={() => setOpen(!open)} accessibilityState={{ expanded: open }} style={{ flexDirection: 'row', alignItems: 'center', gap: 12, minHeight: 44 }}>
                <Icon name={kind.icon} color={colors.forest} />
                <View style={{ flex: 1, gap: 1 }}>
                    <Text size={14} weight="semibold" style={{ lineHeight: 19 }}>{stop.name}</Text>
                    <Text size={13} color={stop.booking === 'todo' ? colors.variant : colors.muted}>
                        {[kind.label.toLowerCase(), stop.at_m === null ? null : `ao km ${(stop.at_m / 1000).toFixed(1).replace('.', ',')}`, booking].filter(Boolean).join(' · ')}
                    </Text>
                </View>
                <View style={{ transform: [{ rotate: open ? '-90deg' : '90deg' }] }}><Icon name="chevron" size={16} color={colors.muted} /></View>
            </Touch>
            {open && (
                <View style={{ gap: 8, paddingLeft: 36 }}>
                    {stop.note && <Text size={14} color={colors.text} style={{ lineHeight: 20 }}>{stop.note}</Text>}
                    <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>
                        {phone && <Button title="Ligar" kind="outline" small onPress={() => void Linking.openURL(`tel:${phone.replace(/[^\d+]/g, '')}`)} />}
                        {website && /^https?:/.test(website) && <Button title="Site" icon="globe" kind="outline" small onPress={() => void Linking.openURL(website)} />}
                        {canEdit && stop.booking !== 'done' && <Button title="Já reservei" icon="check" kind="outline" small onPress={() => onBooking('done')} />}
                        {canEdit && stop.booking !== 'todo' && <Button title="Por reservar" kind="outline" small onPress={() => onBooking('todo')} />}
                        {canEdit && <Button title="Tirar" kind="danger" small onPress={onRemove} />}
                    </View>
                </View>
            )}
        </View>
    );
}

/** Escolher um sítio perto da etapa, ou escrever o nome de outro. */
function AddStop({ path, leg, first, onClose, onAdded }: {
    path: string; leg: Leg; first: StopKind; onClose: () => void; onAdded: (stops: Stop[]) => void;
}) {
    const { data, error, loading, reload } = useApi<{ data: Nearby[] }>(`${path}/legs/${leg.id}/nearby`);
    const [kind, setKind] = useState<StopKind>(first);
    const [name, setName] = useState('');
    const [busy, setBusy] = useState(false);
    const [failed, setFailed] = useState<string | null>(null);
    const length = leg.track.distance_m;
    // Para dormir interessa o que fica perto do fim do dia; o resto vai pela ordem de passagem.
    const places = (data?.data ?? []).filter((p) => p.group === KINDS[kind].group)
        .sort((a, b) => (kind === 'sleep' ? b.at_m - a.at_m : a.at_m - b.at_m));

    const add = async (place: Pick<Nearby, 'poi_id' | 'name' | 'lat' | 'lon'> | null) => {
        setBusy(true);
        setFailed(null);
        try {
            const { data: list } = await api<{ data: Stop[] }>(`${path}/stops`, {
                method: 'POST',
                body: {
                    leg_id: leg.id, kind,
                    ...(place?.poi_id ? { poi_id: place.poi_id } : place ? { name: place.name, lat: place.lat, lon: place.lon } : { name: name.trim() }),
                },
            });
            onAdded(list);
        } catch (e) {
            setFailed(errorMessage(e));
            setBusy(false);
        }
    };

    return (
        <Sheet open title={`${KINDS[kind].ask} no dia ${leg.day}?`} onClose={onClose}>
            <Segmented label="Tipo de sítio" value={kind} onChange={setKind}
                options={(Object.keys(KINDS) as StopKind[]).map((value) => ({ value, label: KINDS[value].label }))} />
            <ErrorText>{failed}</ErrorText>
            {!data && <Notice loading={loading} text={error} onRetry={() => void reload()} />}
            {places.slice(0, 40).map((p) => (
                <Touch key={p.key} disabled={busy} onPress={() => void add(p)} style={styles.place}>
                    <View style={{ width: 12, height: 12, borderRadius: 6, backgroundColor: poiColor(p.group, p.category) }} />
                    <View style={{ flex: 1, gap: 1 }}>
                        <Text size={14} weight="semibold" style={{ lineHeight: 19 }}>{p.name}</Text>
                        <Text size={13} color={colors.muted}>
                            {length - p.at_m < 1000 ? 'No fim do dia' : `A ${km(length - p.at_m)} do fim`} · {shortDistance(p.away_m)} do trilho{p.stamps ? ' · carimba a credencial' : ''}
                        </Text>
                    </View>
                    <Icon name="plus" size={20} color={colors.forest} />
                </Touch>
            ))}
            {data && places.length === 0 && <Text size={14} color={colors.muted}>Não conhecemos nenhum sítio destes perto do trilho.</Text>}
            <Text size={14} weight="bold" style={{ marginTop: 4 }}>É outro sítio?</Text>
            <View style={{ flexDirection: 'row', gap: 8 }}>
                <TextInput accessibilityLabel="Nome do sítio" placeholder="Escreve o nome" placeholderTextColor="#5F6B64" maxLength={200}
                    value={name} onChangeText={setName} style={styles.input} />
                <Button title="Juntar" small disabled={name.trim() === '' || busy} onPress={() => void add(null)} />
            </View>
        </Sheet>
    );
}

const styles = StyleSheet.create({
    place: { flexDirection: 'row', alignItems: 'center', gap: 12, padding: 12, minHeight: 56, borderRadius: 14, backgroundColor: colors.surface },
    input: {
        flex: 1, borderWidth: 1, borderColor: colors.border, borderRadius: 14, backgroundColor: colors.surface, minHeight: 44,
        paddingHorizontal: 14, fontFamily: fonts.regular, fontSize: 16, color: colors.ink,
    },
});
