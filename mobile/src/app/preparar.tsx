import * as Location from 'expo-location';
import * as Linking from 'expo-linking';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useCallback, useEffect, useMemo, useState } from 'react';
import { ScrollView, StyleSheet, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { Facts } from '@/components/facts';
import { Icon } from '@/components/icon';
import { Map } from '@/components/map';
import { ElevationProfile } from '@/components/profile';
import { Button, Card, Chip, ErrorText, Label, Notice, SwitchRow, Text, Title, TopBar, Touch } from '@/components/ui';
import { errorMessage } from '@/lib/api';
import { travelTime } from '@/lib/copilot';
import { EMPTY_DRAFT } from '@/lib/draft';
import { downloadPois, followLeg, setFollow, useFollow, type Follow } from '@/lib/follow';
import { climb, duration, hour, km, names, plural } from '@/lib/format';
import { boundsOf } from '@/lib/geo';
import { useSession } from '@/lib/session';
import { updateSettings, useSettings } from '@/lib/settings';
import { activities, colors, modeOf } from '@/lib/theme';
import type { ItineraryDetail } from '@/lib/types';
import { useApi } from '@/lib/use-api';
import { queueEntry, queueStart } from '@/recording/outbox';
import { askForNotice } from '@/recording/gps';
import { getRecorder, start } from '@/recording/recorder';
import { syncPending } from '@/recording/sync';
import { GUEST } from '@/recording/types';

/**
 * Antes de sair. Abre com o dia de uma rota (`rota` e `dia`), com o trilho
 * escolhido antes, ou sem seguir nada (`livre`).
 */
export default function BeforeLeaving() {
    const params = useLocalSearchParams<{ rota?: string; dia?: string; livre?: string }>();
    const current = useFollow();
    const free = params.livre === '1';
    const slug = free ? null : (params.rota ?? current?.itinerarySlug ?? null);
    const route = useApi<ItineraryDetail>(slug && `itineraries/${encodeURIComponent(slug)}`);
    const leg = params.dia ? route.data?.data.legs.find((l) => String(l.id) === params.dia) : undefined;
    const canStart = route.data?.meta.can_start ?? false;

    useEffect(() => {
        if (leg && route.data && (current?.legId !== leg.id || current.mine !== canStart)) {
            setFollow(followLeg(route.data.data, leg, canStart));
        }
    }, [leg, route.data, current, canStart]);

    const follow = free ? null : current;
    const waiting = params.dia !== undefined && String(follow?.legId) !== params.dia;

    if (waiting) {
        return (
            <View style={{ flex: 1 }}>
                <TopBar title="Antes de sair" />
                <Notice loading={route.loading || leg !== undefined} text={route.error ?? 'Este dia já não existe na rota.'} onRetry={() => void route.reload()} />
            </View>
        );
    }

    return <Form key={follow?.trackId ?? 'livre'} follow={follow} route={route.data} />;
}

function Form({ follow, route }: { follow: Follow | null; route: ItineraryDetail | null }) {
    const router = useRouter();
    const insets = useSafeAreaInsets();
    const { user } = useSession();
    const settings = useSettings();
    const [activity, setActivity] = useState(follow?.activityType ?? 'hiking');
    const [starting, setStarting] = useState(false);
    const [options, setOptions] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [denied, setDenied] = useState(false);
    const mode = modeOf(activity);
    const activityLabel = activities.find((a) => a.value === activity)?.label ?? 'Percurso';

    // O dia de uma rota que eu faço: a gravação fica lá e posso avisar no feed.
    const day = follow?.mine && follow.itinerarySlug && follow.legId && route
        ? { slug: follow.itinerarySlug, route: route.data.name, legId: follow.legId, day: follow.day ?? null, name: follow.name } : null;
    const started = route?.meta.crew?.find((m) => m.user.id === user?.id)?.started_at ?? null;
    const company = [
        ...(route?.meta.crew ?? []).map((m) => m.user), ...(route?.meta.members ?? []).map((m) => m.user),
    ].filter((p, i, list) => p.id !== user?.id && list.findIndex((o) => o.id === p.id) === i).map((p) => p.name);
    // O início só o veem os convidados; daí para a frente é uma nota normal, que numa rota pública diz a todos onde se anda.
    const openFeed = started !== null && route !== null && route.data.visibility !== 'private' && route.data.feed_visibility !== 'members';
    const [announce, setAnnounce] = useState<boolean | null>(null);
    const announcing = day !== null && user != null && (announce ?? (settings.announce && !openFeed));

    const begin = async () => {
        setStarting(true);
        setError(null);
        try {
            const { granted } = await Location.requestForegroundPermissionsAsync();
            setDenied(!granted);
            if (!granted) {
                setError('Para gravar, o james precisa de saber onde estás. Autoriza a localização exata, durante a utilização da app.');
                setStarting(false);

                return;
            }
            await askForNotice();
            if (!getRecorder().activity) {
                const now = new Date();
                await start({
                    userId: user?.id ?? GUEST, activityType: activity, mode, follow, day,
                    name: follow?.name ?? `${activityLabel}, ${now.getDate()}/${now.getMonth() + 1} às ${hour(now)}`,
                });
                if (announcing && user) {
                    const to = { userId: user.id, slug: day.slug, route: day.route };
                    if (started === null) {
                        queueStart(to);
                    } else {
                        queueEntry({ ...to, legId: day.legId, at: null }, EMPTY_DRAFT, `Comecei o dia ${day.day}`, true);
                    }
                    void syncPending(user.id);
                }
            }
            router.replace('/copiloto');
        } catch {
            setError('Não consegui ligar o GPS. Confirma que a localização do telemóvel está ligada e tenta outra vez.');
            setStarting(false);
        }
    };

    return (
        <View style={{ flex: 1 }}>
            <TopBar title={follow ? 'Antes de sair' : 'Gravar uma saída'} />
            <ScrollView contentContainerStyle={{ paddingHorizontal: 16, paddingBottom: 20, gap: 14 }}>
                {follow ? <Stage follow={follow} mode={mode} /> : (
                    <Text color={colors.muted} style={{ lineHeight: 21 }}>
                        A app regista por onde andas. No fim escolhes se fica só para ti e se faz parte de uma rota.
                    </Text>
                )}
                {!follow && <Activities value={activity} onChange={setActivity} />}
                {follow && <Offline key={follow.trackId} follow={follow} />}
                {day && user && (
                    <Card>
                        <SwitchRow title="Avisar no feed que comecei" last value={announcing}
                            detail={openFeed ? 'Toda a gente que abre esta rota vê' : company.length > 0 ? `Veem: ${names(company.slice(0, 4))}` : 'Só o veem as pessoas que convidares'}
                            onChange={(value) => {
                                setAnnounce(value);
                                if (!openFeed) {
                                    updateSettings({ announce: value });
                                }
                            }} />
                    </Card>
                )}
                {follow && !user && (
                    <Text size={13} color={colors.muted} style={{ lineHeight: 19 }}>Podes seguir e gravar sem conta. No fim, entras se quiseres guardar.</Text>
                )}
                <Card>
                    <Touch onPress={() => setOptions(!options)} accessibilityState={{ expanded: options }}
                        style={{ flexDirection: 'row', alignItems: 'center', gap: 12, padding: 14, minHeight: 52 }}>
                        <Icon name="settings" color={colors.forest} />
                        <Text weight="semibold" style={{ flex: 1 }}>
                            Opções: {[follow ? `voz ${settings.voice ? 'ligada' : 'desligada'}` : null, follow ? activityLabel.toLowerCase() : null, `ecrã ${settings.keepAwake ? 'sempre ligado' : 'normal'}`].filter(Boolean).join(', ')}
                        </Text>
                        <View style={{ transform: [{ rotate: options ? '-90deg' : '90deg' }] }}><Icon name="chevron" size={18} color={colors.muted} /></View>
                    </Touch>
                    {options && (
                        <>
                            {follow && (
                                <>
                                    <SwitchRow title="Avisos por voz" detail="Viragens e saídas do trilho, também com o ecrã desligado" value={settings.voice} onChange={(voice) => updateSettings({ voice })} />
                                    <SwitchRow title="Subidas e última água" detail="Antes de começarem, com a distância" value={settings.climbs} onChange={(climbs) => updateSettings({ climbs })} />
                                </>
                            )}
                            <SwitchRow title="Pausa automática" detail="Parado mais de um minuto não conta" value={settings.autoPause} onChange={(autoPause) => updateSettings({ autoPause })} />
                            <SwitchRow title="Manter o ecrã ligado" detail="Gasta mais bateria. A gravação continua com ele desligado" value={settings.keepAwake} onChange={(keepAwake) => updateSettings({ keepAwake })} last />
                        </>
                    )}
                </Card>
                {options && follow && <Activities value={activity} onChange={setActivity} />}
            </ScrollView>
            <View style={[styles.bottom, { paddingBottom: insets.bottom + 10 }]}>
                <ErrorText>{error}</ErrorText>
                {denied && <Button title="Abrir as definições do telemóvel" kind="outline" small onPress={() => void Linking.openSettings()} />}
                <Button title="Começar" kind="go" loading={starting} onPress={() => void begin()} />
            </View>
        </View>
    );
}

function Activities({ value, onChange }: { value: string; onChange: (value: string) => void }) {
    return (
        <View style={{ gap: 8 }}>
            <Label>Como vais</Label>
            <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>
                {activities.map((a) => <Chip key={a.value} label={a.label} selected={value === a.value} onPress={() => onChange(a.value)} />)}
            </View>
        </View>
    );
}

function Stage({ follow, mode }: { follow: Follow; mode: 'foot' | 'bike' }) {
    const { distance, gain, line, trackId } = follow;
    const target = useMemo(() => {
        const bounds = boundsOf(line);

        return bounds ? { key: `stage-${trackId}`, bounds } : null;
    }, [line, trackId]);

    return (
        <Card>
            <View style={{ height: 180 }}>
                <Map lines={[{ id: 'stage', coordinates: line, color: colors.forest }]} target={target} interactive={false} />
            </View>
            <View style={{ padding: 16, gap: 10 }}>
                <View style={{ gap: 3 }}>
                    {follow.context && <Label>{follow.context}</Label>}
                    <Title size={23}>{follow.name}</Title>
                </View>
                <Facts items={[
                    { value: km(distance), label: 'distância' }, { value: climb(gain), label: 'subida' },
                    { value: duration(travelTime(distance, gain, mode)), label: 'a andar' },
                ]} />
                <ElevationProfile line={line} height={70} />
            </View>
        </Card>
    );
}

/** O trilho já está no telemóvel; os sítios à volta descarregam-se aqui. */
function Offline({ follow }: { follow: Follow }) {
    const [error, setError] = useState<string | null>(null);

    const download = useCallback(async () => {
        setError(null);
        try {
            await downloadPois(follow);
        } catch (e) {
            setError(errorMessage(e));
        }
    }, [follow]);

    useEffect(() => {
        if (!follow.poisReady) {
            void download();
        }
    }, [follow, download]);

    return (
        <Card style={{ padding: 14, flexDirection: 'row', alignItems: 'center', gap: 12 }}>
            <Icon name={follow.poisReady ? 'check' : 'download'} color={colors.forest} />
            <View style={{ flex: 1, gap: 2 }}>
                <Text weight="bold">
                    {follow.poisReady ? 'Pronto para andar sem rede' : error ? 'Faltam os sítios à volta' : 'A guardar os sítios à volta…'}
                </Text>
                <Text size={13} color={colors.muted} style={{ lineHeight: 18 }}>
                    {follow.poisReady
                        ? `Trilho e ${plural(follow.pois.length, 'sítio', 'sítios')} no telemóvel. O fundo do mapa ainda precisa de rede.`
                        : (error ?? 'O trilho já está guardado no telemóvel.')}
                </Text>
            </View>
            {error && <Button title="Tentar" kind="outline" small onPress={() => void download()} />}
        </Card>
    );
}

const styles = StyleSheet.create({
    bottom: { backgroundColor: colors.surface, borderTopWidth: 1, borderTopColor: colors.line, paddingHorizontal: 16, paddingTop: 12, gap: 8 },
});
