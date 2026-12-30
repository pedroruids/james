import * as Linking from 'expo-linking';
import { useFocusEffect, useLocalSearchParams, useRouter } from 'expo-router';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { ScrollView, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { DeviceSheet } from '@/components/device-sheet';
import { EntryCard } from '@/components/entry-card';
import { EntryFields, isReady } from '@/components/entry-fields';
import { Icon } from '@/components/icon';
import { Map } from '@/components/map';
import { RoutePeople } from '@/components/route-people';
import { RoutePlan } from '@/components/route-plan';
import { SealButton } from '@/components/seal-button';
import { Choice, Sheet } from '@/components/sheet';
import { BackButton, Button, Card, IconButton, Label, Notice, OfflineBanner, Segmented, Text, Title, Touch } from '@/components/ui';
import { DayWeatherView, WeatherLine } from '@/components/weather';
import { api, errorMessage } from '@/lib/api';
import { API_URL } from '@/lib/config';
import { EMPTY_DRAFT, isEmpty, type Draft } from '@/lib/draft';
import { followLeg, poisAlong, savedPois, savePois, setFollow, useFollow } from '@/lib/follow';
import { climb, dayOf, km, plural, wholeKm } from '@/lib/format';
import { boundsOf, mergeBounds } from '@/lib/geo';
import { dateOfDay, departure, progress, stagesOf } from '@/lib/route-day';
import { useSession } from '@/lib/session';
import { shareLink } from '@/lib/share';
import { colors, poiTabs } from '@/lib/theme';
import type { DayWeather, DoneLeg, ItineraryDetail, Leg, PoiGroup } from '@/lib/types';
import { useApi } from '@/lib/use-api';
import { useRouteWeather } from '@/lib/use-route-weather';
import { queueEntry, useOutbox } from '@/recording/outbox';
import { useRecorder } from '@/recording/recorder';
import { syncPending } from '@/recording/sync';

const VISIBILITY = { public: 'pública', unlisted: 'por link', private: 'privada' };
const GROUPS = poiTabs.filter((t) => t.key !== 'beber') as readonly { key: PoiGroup; name: string; color: string }[];
const TABS = ['legs', 'plan', 'feed', 'people'] as const;
type Tab = (typeof TABS)[number];

export default function RouteScreen() {
    const { slug, tab: asked } = useLocalSearchParams<{ slug: string; tab?: string }>();
    const router = useRouter();
    const insets = useSafeAreaInsets();
    const { data, error, stale, reload, setData } = useApi<ItineraryDetail>(`itineraries/${encodeURIComponent(slug)}`);
    const weather = useRouteWeather(data ? slug : null);
    const { user } = useSession();
    const recording = useRecorder().activity !== null;
    const [tab, setTab] = useState<Tab>(TABS.find((t) => t === asked) ?? 'legs');
    const [picked, setPicked] = useState<number | null>(null);
    const [menu, setMenu] = useState(false);
    const [sending, setSending] = useState<Leg | null>(null);
    const itinerary = data?.data;
    const legs = useMemo(() => itinerary?.legs ?? [], [itinerary]);
    const pickedLeg = legs.find((l) => l.id === picked);
    const target = useMemo(() => {
        const bounds = pickedLeg
            ? boundsOf(pickedLeg.track.geometry.coordinates)
            : mergeBounds(legs.map((l) => boundsOf(l.track.geometry.coordinates)));

        return bounds ? { key: `leg-${pickedLeg?.id ?? 'all'}`, bounds } : null;
    }, [legs, pickedLeg]);

    const opened = useRef(false);
    useFocusEffect(useCallback(() => {
        if (opened.current) {
            void reload();
        }
        opened.current = true;
    }, [reload]));

    if (!data || !itinerary) {
        return (
            <View style={{ flex: 1, paddingTop: insets.top + 8 }}>
                <View style={{ paddingHorizontal: 12 }}><BackButton /></View>
                <Notice loading={!error} text={error} onRetry={() => void reload()} />
            </View>
        );
    }

    const { meta } = data;
    const { totals } = itinerary;
    const status = progress(data, user?.id);
    const today = meta.can_start && !status.finished && !status.ended ? stagesOf(data).find((l) => l.day === status.day) : undefined;
    const from = departure(data, user?.id);
    const weatherOf = (leg: Leg) => weather.data?.days.find((d) => d.leg_id === leg.id);
    const doneOf = (leg: Leg) => meta.done.find((d) => d.leg_id === leg.id && d.done);
    // Sem dia marcado, o menu serve o próximo por fazer.
    const forDevice = pickedLeg ?? today ?? legs[0];

    const begin = (leg: Leg) => {
        if (recording) {
            router.push('/copiloto');
        } else {
            setFollow(followLeg(itinerary, leg, meta.can_start));
            router.push({ pathname: '/preparar', params: { rota: itinerary.slug, dia: String(leg.id) } });
        }
    };
    const addFile = (leg: Leg) => router.push({ pathname: '/juntar', params: { rota: itinerary.slug, dia: String(leg.id) } });

    const tabs = [
        { value: 'legs' as Tab, label: 'Percurso' },
        ...(meta.stops && user ? [{ value: 'plan' as Tab, label: 'Dormir e comer' }] : []),
        { value: 'feed' as Tab, label: 'Feed' },
        ...(meta.members && user ? [{ value: 'people' as Tab, label: 'Pessoas' }] : []),
    ];
    const shown = tabs.some((t) => t.value === tab) ? tab : 'legs';

    return (
        <View style={{ flex: 1 }}>
            <ScrollView contentContainerStyle={{ paddingBottom: insets.bottom + 24 }} keyboardShouldPersistTaps="handled">
                <View style={{ height: 230 }}>
                    <Map target={target} interactive={false} padding={{ top: insets.top + 44, right: 32, bottom: 22, left: 32 }}
                        lines={legs.map((l) => ({
                            id: String(l.id), coordinates: l.track.geometry.coordinates, dashed: l.kind === 'optional',
                            color: l.kind === 'optional' ? colors.variant : colors.forest, opacity: pickedLeg && pickedLeg.id !== l.id ? 0.35 : 1,
                        }))} />
                </View>
                <View style={{ padding: 16, gap: 12 }}>
                    <OfflineBanner visible={stale} />
                    <View style={{ gap: 3 }}>
                        <Label>{meta.caminho ? (meta.caminho.kind === 'gr' ? 'Grande Rota' : 'Caminho de Santiago') : `Rota ${VISIBILITY[itinerary.visibility]}`} · {plural(totals.stages, 'dia', 'dias')}</Label>
                        <Title size={24}>{itinerary.name}</Title>
                        <Text size={14} color={colors.muted}>
                            {wholeKm(totals.distance_m)} · {climb(totals.elevation_gain_m)}
                            {itinerary.user && !meta.caminho && itinerary.user.id !== user?.id ? ` · por ${itinerary.user.name}` : ''}
                        </Text>
                    </View>
                    {meta.can_start && status.started && (
                        <View style={{ gap: 6 }}>
                            <Text size={14} weight="semibold">
                                {status.finished ? 'Rota feita!' : status.ended ? 'Rota terminada' : `Dia ${status.day} de ${totals.stages}`} · {wholeKm(status.doneMeters)} de {wholeKm(totals.distance_m)} feitos
                            </Text>
                            <View style={{ height: 8, borderRadius: 4, backgroundColor: colors.track, overflow: 'hidden' }}>
                                <View style={{ height: 8, borderRadius: 4, backgroundColor: colors.forest, width: `${Math.min(100, (status.doneMeters / Math.max(1, totals.distance_m)) * 100)}%` }} />
                            </View>
                        </View>
                    )}
                    {meta.caminho && (
                        <Card style={{ padding: 14, gap: 10 }}>
                            <Text style={{ lineHeight: 21 }}>Escolhe de onde a onde e quantos dias. Fica uma rota tua, que podes mudar.</Text>
                            <Button title={meta.caminho.kind === 'gr' ? 'Fazer esta rota' : 'Fazer este Caminho'} kind="go"
                                onPress={() => void Linking.openURL(`${API_URL}/caminhos/${meta.caminho!.slug}/fazer?modo=${meta.caminho!.param}`)} />
                        </Card>
                    )}
                    {tabs.length > 1 && <Segmented fit label="Partes da rota" value={shown} onChange={setTab} options={tabs} />}

                    {shown === 'legs' && (
                        <>
                            {today && (
                                <Card style={{ padding: 16, gap: 10, borderWidth: 2, borderColor: colors.caminho }}>
                                    <View style={{ gap: 2 }}>
                                        <Label>{status.started ? 'A seguir' : 'Para começar'}, dia {today.day}</Label>
                                        <Text size={17} weight="bold">{today.name}</Text>
                                        <Text size={14} color={colors.muted}>{km(today.track.distance_m)} · {climb(today.track.elevation_gain_m)}</Text>
                                    </View>
                                    <DayWeatherView weather={weatherOf(today)} stale={weather.stale} />
                                    <Button title={recording ? 'Voltar à gravação' : `Começar o dia ${today.day}`} kind="go" onPress={() => begin(today)} />
                                    {status.started && <Button title="Já fiz, juntar o GPX" icon="file" kind="outline" small onPress={() => addFile(today)} />}
                                </Card>
                            )}
                            {itinerary.description && <Text color={colors.text} style={{ lineHeight: 22 }}>{itinerary.description}</Text>}
                            {legs.map((leg) => (
                                <LegRow key={leg.id} leg={leg} done={doneOf(leg)} date={dateOfDay(from, leg.day)} selected={leg.id === picked} weather={doneOf(leg) ? undefined : weatherOf(leg)}
                                    onPress={() => setPicked(leg.id === picked ? null : leg.id)}>
                                    {!doneOf(leg) && <DayWeatherView weather={weatherOf(leg)} stale={weather.stale} />}
                                    <Along groups={Array.isArray(itinerary.poi_groups) ? undefined : itinerary.poi_groups[leg.id]} />
                                    <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>
                                        {leg.id !== today?.id && !doneOf(leg) && (
                                            <Button title={meta.can_start ? 'Começar' : 'Seguir'} kind="go" small onPress={() => begin(leg)} />
                                        )}
                                        {doneOf(leg) && <Button title="Ver o que fiz" kind="outline" small
                                            onPress={() => router.push({ pathname: '/trilho/[id]', params: { id: doneOf(leg)!.track_ids[0] } })} />}
                                        {meta.can_start && !doneOf(leg) && leg.id !== today?.id && <Button title="Juntar o GPX" icon="file" kind="outline" small onPress={() => addFile(leg)} />}
                                        <Button title="Enviar para o dispositivo" icon="device" kind="outline" small onPress={() => setSending(leg)} />
                                    </View>
                                </LegRow>
                            ))}
                            {legs.length === 0 && <Notice text="Esta rota ainda não tem trilhos." />}
                            {(meta.seals.count > 0 || meta.can_seal) && (
                                <SealButton path={`itineraries/${itinerary.slug}`} seals={meta.seals} canSeal={meta.can_seal} size={28}
                                    onChange={(seals) => setData((d) => ({ ...d, meta: { ...d.meta, seals } }))} />
                            )}
                        </>
                    )}
                    {shown === 'plan' && user && (
                        <RoutePlan detail={data} userId={user.id} onChange={(stops) => setData((d) => ({ ...d, meta: { ...d.meta, stops } }))} />
                    )}
                    {shown === 'feed' && <RouteFeed detail={data} userId={user?.id} leg={today} setData={setData} reload={reload} />}
                    {shown === 'people' && user && (
                        <RoutePeople detail={data} userId={user.id} onChange={() => void reload()}
                            onVisibility={(visibility) => setData((d) => ({ ...d, data: { ...d.data, visibility } }))} />
                    )}
                </View>
            </ScrollView>
            <View style={{ position: 'absolute', top: insets.top + 4, left: 12, right: 12, flexDirection: 'row', justifyContent: 'space-between' }}>
                <BackButton floating />
                <IconButton icon="more" label="Mais opções da rota" floating onPress={() => setMenu(true)} />
            </View>
            <RouteMenu open={menu} onClose={() => setMenu(false)} detail={data} leg={forDevice} onSend={setSending} />
            {sending && (
                <DeviceSheet open onClose={() => setSending(null)} name={sending.day === null ? sending.name : `Dia ${sending.day}: ${sending.name}`}
                    path={`itineraries/${encodeURIComponent(itinerary.slug)}/legs/${sending.id}`} />
            )}
        </View>
    );
}

/** O menu do canto: tudo o que se faz à rota inteira. */
function RouteMenu({ open, onClose, detail, leg, onSend }: {
    open: boolean; onClose: () => void; detail: ItineraryDetail; leg: Leg | undefined; onSend: (leg: Leg) => void;
}) {
    const { data: route, meta } = detail;
    const path = `itineraries/${encodeURIComponent(route.slug)}`;
    const site = `${API_URL}/rotas/${route.slug}`;
    const [error, setError] = useState<string | null>(null);
    const [saving, setSaving] = useState<string | null>(null);
    const [offline, setOffline] = useState(false);

    const share = async () => {
        setError(null);
        try {
            const url = meta.can_edit ? (await api<{ data: { url: string } }>(`${path}/share`)).data.url : site;
            await shareLink(url, route.name);
        } catch (e) {
            setError(errorMessage(e));
        }
    };

    const keep = async () => {
        setError(null);
        try {
            for (const [i, l] of route.legs.entries()) {
                setSaving(`A guardar ${i + 1} de ${route.legs.length}…`);
                if (!savedPois(l.track.id)) {
                    savePois(l.track.id, await poisAlong(l.track.geometry.coordinates));
                }
            }
            setOffline(true);
        } catch (e) {
            setError(errorMessage(e));
        }
        setSaving(null);
    };

    return (
        <Sheet open={open} title={route.name} onClose={onClose}>
            {leg && (
                <Choice icon="device" title="Enviar para o dispositivo" detail={`${leg.day === null ? leg.name : `Dia ${leg.day}`}, em GPX, para Karoo, Garmin ou Wahoo`} onPress={() => {
                    onClose();
                    onSend(leg);
                }} />
            )}
            <Choice icon={offline ? 'check' : 'download'} title={offline ? 'Guardada no telemóvel' : 'Guardar para usar sem rede'} disabled={saving !== null}
                detail={saving ?? 'Os trilhos e os sítios. O fundo do mapa ainda precisa de rede.'} onPress={() => void keep()} />
            {(route.visibility !== 'private' || meta.can_edit) && (
                <Choice icon="share" title="Partilhar a rota" onPress={() => void share()}
                    detail={route.visibility === 'private' ? 'É privada: só abre a quem convidares em Pessoas' : 'Manda o endereço a alguém'} />
            )}
            {meta.can_edit && (
                <Choice icon="settings" title="Ajustar as etapas" detail="Abre no site" onPress={() => void Linking.openURL(`${site}/etapas`)} />
            )}
            <Choice icon="globe" title="Abrir no site" onPress={() => void Linking.openURL(site)} />
            {error && <Text size={14} color={colors.danger}>{error}</Text>}
        </Sheet>
    );
}

function RouteFeed({ detail, userId, leg, setData, reload }: {
    detail: ItineraryDetail; userId: number | undefined; leg: Leg | undefined;
    setData: (update: (current: ItineraryDetail) => ItineraryDetail) => void; reload: () => Promise<void>;
}) {
    const { data: route, meta } = detail;
    const [writing, setWriting] = useState(false);
    const [draft, setDraft] = useState<Draft>(EMPTY_DRAFT);
    const waiting = useOutbox().filter((p) => p.slug === route.slug && p.userId === userId);
    const before = useRef(waiting.length);
    const count = waiting.length;

    // O que saiu da fila já está no servidor.
    useEffect(() => {
        if (count < before.current) {
            void reload();
        }
        before.current = count;
    }, [count, reload]);

    const publish = () => {
        if (userId === undefined) {
            return;
        }
        queueEntry({ userId, slug: route.slug, route: route.name, legId: null, at: null }, draft, leg ? `Dia ${leg.day}` : route.name);
        void syncPending(userId);
        setDraft(EMPTY_DRAFT);
        setWriting(false);
    };

    return (
        <>
            {meta.can_post && userId !== undefined && <Button title="Contar uma novidade" icon="camera" kind="outline" onPress={() => setWriting(true)} />}
            {count > 0 && <Text size={14} color={colors.muted}>{waiting.some((p) => p.error) ? 'Há publicações por enviar. Vê em Os meus.' : 'A enviar. Sem rede, segue assim que houver.'}</Text>}
            {route.entries.map((entry) => (
                <EntryCard key={entry.id} entry={entry} inItinerary onSeals={(seals) => setData((d) => ({
                    ...d, data: { ...d.data, entries: d.data.entries.map((e) => (e.id === entry.id ? { ...e, seals } : e)) },
                }))} />
            ))}
            {route.entries.length === 0 && <Notice text={route.feed_hidden ? 'O feed desta rota é só para convidados.' : 'Ainda não há publicações nesta rota.'} />}
            <Sheet open={writing} title="Contar uma novidade" onClose={() => setWriting(false)}>
                <EntryFields value={draft} onChange={setDraft} placeholder="O que queres contar?" />
                <Button title="Publicar" disabled={isEmpty(draft) || !isReady(draft)} onPress={publish} />
            </Sheet>
        </>
    );
}

/** Quantos sítios há pelo caminho, por tipo. */
function Along({ groups }: { groups: Partial<Record<PoiGroup, number>> | undefined }) {
    const found = GROUPS.filter((g) => groups?.[g.key]);

    return found.length === 0 ? null : (
        <Text size={13} color={colors.muted}>Pelo caminho: {found.map((g) => `${groups![g.key]} ${g.name.toLowerCase()}`).join(' · ')}</Text>
    );
}

function LegRow({ leg, done, date, weather, selected, onPress, children }: {
    leg: Leg; done: DoneLeg | undefined; date: Date | null; weather: DayWeather | undefined; selected: boolean; onPress: () => void; children: React.ReactNode;
}) {
    const optional = leg.kind === 'optional';
    const badge = done ? colors.forest : optional ? '#F8E6DA' : colors.chip;

    return (
        <View style={{ backgroundColor: colors.surface, borderRadius: 14, borderWidth: 2, borderColor: selected ? (optional ? colors.variant : colors.forest) : colors.surface }}>
            <Touch onPress={onPress} accessibilityState={{ expanded: selected }} style={{ flexDirection: 'row', gap: 12, alignItems: 'center', padding: 12 }}>
                <View style={{ width: 34, height: 34, borderRadius: 17, alignItems: 'center', justifyContent: 'center', backgroundColor: badge }}>
                    {done ? <Icon name="check" size={18} color="#FFFFFF" strokeWidth={2.6} />
                        : <Text size={14} weight="bold" color={optional ? colors.variant : colors.forest}>{leg.day ?? 'V'}</Text>}
                </View>
                <View style={{ flex: 1, gap: 1 }}>
                    <Text weight="semibold" style={{ lineHeight: 19 }}>{leg.name}</Text>
                    <Text size={13} color={colors.muted}>
                        {[
                            leg.day === null ? `Variante${leg.alternative_to_label ? ` a ${leg.alternative_to_label.toLowerCase()}` : ''}` : `Dia ${leg.day}`,
                            done ? 'feito' : date ? dayOf(date) : null, climb(leg.track.elevation_gain_m),
                        ].filter(Boolean).join(' · ')}
                    </Text>
                    <WeatherLine weather={weather} />
                </View>
                <Text size={14} weight="bold">{km(done?.distance_m ?? leg.track.distance_m)}</Text>
            </Touch>
            {selected && <View style={{ paddingHorizontal: 12, paddingBottom: 12, gap: 10 }}>{children}</View>}
        </View>
    );
}
