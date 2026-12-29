import { useKeepAwake } from 'expo-keep-awake';
import { Redirect, useRouter } from 'expo-router';
import { StatusBar } from 'expo-status-bar';
import { useEffect, useMemo, useState, type ReactNode } from 'react';
import { StyleSheet, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { EntryFields, isReady } from '@/components/entry-fields';
import { Facts } from '@/components/facts';
import { Icon, type IconName } from '@/components/icon';
import { Map } from '@/components/map';
import type { MapTarget } from '@/components/map-types';
import { ElevationProfile } from '@/components/profile';
import { Sheet } from '@/components/sheet';
import { Button, Card, ErrorText, IconButton, Text, Touch } from '@/components/ui';
import { turnText, type Guidance } from '@/lib/copilot';
import { EMPTY_DRAFT, isEmpty, type Draft } from '@/lib/draft';
import { climb, duration, hour, km, shortDistance, thousands } from '@/lib/format';
import { useSession } from '@/lib/session';
import { updateSettings, useSettings } from '@/lib/settings';
import { colors, poiColor } from '@/lib/theme';
import type { LngLat } from '@/lib/types';
import { useRain } from '@/lib/use-rain';
import { activeSeconds } from '@/recording/accumulate';
import { queueEntry } from '@/recording/outbox';
import { dismissAlert, finish, followedRoute, pause, resume, useRecorder } from '@/recording/recorder';
import { syncPending, unsentChanged } from '@/recording/sync';
import type { RouteDay } from '@/recording/types';

export default function Recording() {
    const router = useRouter();
    const insets = useSafeAreaInsets();
    const { activity, guidance, alert, position, trail } = useRecorder();
    const settings = useSettings();
    const { user } = useSession();
    const [now, setNow] = useState(() => Date.now());
    const [error, setError] = useState<string | null>(null);
    const [ending, setEnding] = useState(false);
    const [expanded, setExpanded] = useState(false);
    const [telling, setTelling] = useState(false);
    const recording = activity?.status === 'recording';
    const activityId = activity?.id;
    const route = useMemo(() => (activityId ? followedRoute() : null), [activityId]);
    const line = route?.line;
    // O mapa acompanha quem anda, mas só se move de vez em quando para não gastar bateria.
    const last: LngLat | null = position ?? trail[trail.length - 1] ?? null;
    const spot = last && ([Number(last[0].toFixed(3)), Number(last[1].toFixed(3))] as const);
    const spotKey = spot?.join(',');
    const start = line?.[0];
    const target = useMemo<MapTarget | null>(() => {
        const center = spotKey ? spotKey.split(',').map(Number) as LngLat : start ? [start[0], start[1]] as LngLat : null;

        return center && { key: `at-${center.join()}`, center, zoom: 14.5 };
    }, [spotKey, start]);

    useEffect(() => {
        const timer = setInterval(() => setNow(Date.now()), 1000);

        return () => clearInterval(timer);
    }, []);

    const rain = useRain(recording && user !== null, {
        position: last, route, along: guidance?.along ?? null, mode: activity?.mode ?? 'foot',
    }, now);

    if (!activity) {
        // Ao terminar, quem muda de ecrã é o `end`.
        return ending ? null : <Redirect href="/" />;
    }

    const seconds = activeSeconds(activity, now, settings.autoPause);
    const speed = seconds > 30 ? (activity.distance / seconds) * 3.6 : null;
    const day = activity.day ?? null;

    const toggle = async () => {
        setError(null);
        try {
            await (recording ? pause() : resume());
        } catch {
            setError('Não consegui ligar o GPS. Confirma a localização do telemóvel.');
        }
    };

    const end = async () => {
        setEnding(true);
        const id = await finish();
        unsentChanged();
        if (id) {
            router.replace({ pathname: '/resumo/[id]', params: { id } });
        }
    };

    return (
        <View style={{ flex: 1, backgroundColor: colors.mapGround }}>
            <StatusBar style="dark" />
            {settings.keepAwake && <KeepAwake />}
            <View style={{ flex: 1 }}>
                <Map target={target} position={last} padding={{ top: insets.top + 130, right: 20, bottom: 30, left: 20 }} lines={[
                    ...(line ? [{ id: 'route', coordinates: line, color: colors.forest, width: 6 }] : []),
                    ...(trail.length > 1 ? [{ id: 'trail', coordinates: trail, color: colors.position, width: 4 }] : []),
                ]} />
                <View pointerEvents="box-none" style={{ position: 'absolute', top: insets.top + 8, left: 12, right: 12, gap: 8 }}>
                    <Instruction guidance={guidance} following={route !== null} waiting={position === null} recording={recording} />
                    {alert && (alert.kind === 'climb' || alert.kind === 'back' || alert.kind === 'end') && (
                        <View accessibilityRole="alert" style={styles.alert}>
                            <Icon name={alert.kind === 'climb' ? 'warning' : 'flag'} color={colors.forest} />
                            <Text style={{ flex: 1, lineHeight: 21 }}>{alert.text}</Text>
                            <IconButton icon="close" label="Fechar aviso" onPress={dismissAlert} />
                        </View>
                    )}
                    {rain && (
                        <View accessibilityLiveRegion="polite" style={[styles.alert, styles.rain]}>
                            <Icon name="rain" color={colors.forest} />
                            <View style={{ flex: 1 }}>
                                <Text weight="semibold" style={{ lineHeight: 21 }}>{rain.title}</Text>
                                <Text size={13} color={colors.muted}>{rain.detail} Previsão: Open-Meteo.com</Text>
                            </View>
                        </View>
                    )}
                </View>
                <View style={{ position: 'absolute', right: 12, bottom: 26, gap: 10 }}>
                    {route && (
                        <IconButton icon={settings.voice ? 'voice' : 'mute'} label={settings.voice ? 'Desligar a voz' : 'Ligar a voz'} floating
                            onPress={() => updateSettings({ voice: !settings.voice })} />
                    )}
                    <IconButton icon="pin" label="Ver os sítios à minha volta" floating onPress={() => router.push('/perto')} />
                    {day && user && <IconButton icon="camera" label="Contar a quem acompanha" floating onPress={() => setTelling(true)} />}
                </View>
            </View>

            <View style={[styles.panel, { paddingBottom: insets.bottom + 12 }]}>
                <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
                    <View style={{ width: 10, height: 10, borderRadius: 5, backgroundColor: recording ? '#D63A2A' : colors.muted }} />
                    <Text size={14} weight="semibold" numberOfLines={1} style={{ flex: 1 }}>
                        {recording ? 'A gravar' : 'Em pausa. Nada se perde.'}{recording && day ? ` · dia ${day.day}, ${day.name}` : recording && route ? ` · ${activity.name}` : ''}
                    </Text>
                </View>
                <Facts size={27} items={route ? [
                    { value: km(activity.distance), label: 'feitos' },
                    { value: km(guidance?.remaining ?? route.length), label: 'faltam' },
                    { value: duration(seconds), label: 'a andar' },
                ] : [
                    { value: km(activity.distance), label: 'feitos' },
                    { value: duration(seconds), label: 'a andar' },
                    { value: climb(activity.gain), label: 'subida' },
                ]} />
                {guidance?.nextPoi && !guidance.offRoute && (
                    <View style={styles.next}>
                        <View style={{ width: 12, height: 12, borderRadius: 6, backgroundColor: poiColor(guidance.nextPoi.group, guidance.nextPoi.category) }} />
                        <View style={{ flex: 1 }}>
                            <Text size={14} weight="semibold" numberOfLines={1}>{guidance.nextPoi.name}</Text>
                            <Text size={12} color={colors.muted}>{guidance.nextPoi.categoryName}, daqui a {shortDistance(guidance.nextPoi.distance)}</Text>
                        </View>
                    </View>
                )}
                {expanded && line && (
                    <View style={{ gap: 8 }}>
                        <Facts size={18} items={[
                            { value: guidance ? hour(new Date(now + guidance.eta * 1000)) : '…', label: 'chegada' },
                            { value: guidance ? `↑ ${thousands(Math.round(guidance.climbLeft))} m` : '…', label: 'ainda a subir' },
                            { value: speed === null ? '…' : `${speed.toFixed(1).replace('.', ',')} km/h`, label: 'média' },
                        ]} />
                        <ElevationProfile line={line} height={64} along={guidance?.along ?? activity.along} />
                    </View>
                )}
                {route && (
                    <Touch onPress={() => setExpanded(!expanded)} accessibilityState={{ expanded }} style={{ minHeight: 40, justifyContent: 'center', alignItems: 'center' }}>
                        <Text size={14} weight="semibold" color={colors.forest}>{expanded ? 'Ver menos' : 'Ver altitude e chegada'}</Text>
                    </Touch>
                )}
                <ErrorText>{error}</ErrorText>
                {recording ? <Button title="Pausa" icon="pause" kind="outline" onPress={() => void toggle()} /> : (
                    <View style={{ flexDirection: 'row', gap: 10 }}>
                        <Button title="Continuar" kind="go" style={{ flex: 1 }} disabled={ending} onPress={() => void toggle()} />
                        <Button title="Terminar" style={{ flex: 1 }} loading={ending} onPress={() => void end()} />
                    </View>
                )}
            </View>
            {day && user && <Tell open={telling} onClose={() => setTelling(false)} day={day} userId={user.id} at={last} />}
        </View>
    );
}

/** Contar no feed a meio do caminho. A gravação continua. */
function Tell({ open, onClose, day, userId, at }: { open: boolean; onClose: () => void; day: RouteDay; userId: number; at: LngLat | null }) {
    const [draft, setDraft] = useState<Draft>(EMPTY_DRAFT);

    const publish = () => {
        queueEntry({ userId, slug: day.slug, route: day.route, legId: day.legId, at }, draft, `Dia ${day.day}, a caminho`);
        void syncPending(userId);
        setDraft(EMPTY_DRAFT);
        onClose();
    };

    return (
        <Sheet open={open} title="Contar a quem acompanha" onClose={onClose}>
            <Text size={14} color={colors.muted}>Vai para o feed do dia {day.day}. A gravação continua.</Text>
            <EntryFields value={draft} onChange={setDraft} placeholder="Como está a correr?" canPlace={at !== null} />
            <Button title="Publicar" disabled={isEmpty(draft) || !isReady(draft)} onPress={publish} />
            <Text size={13} color={colors.muted} style={{ textAlign: 'center' }}>Sem rede, segue assim que houver.</Text>
        </Sheet>
    );
}

function KeepAwake() {
    useKeepAwake();

    return null;
}

/** O que fazer agora: a única coisa a ler de relance. */
function Instruction({ guidance, following, waiting, recording }: { guidance: Guidance | null; following: boolean; waiting: boolean; recording: boolean }): ReactNode {
    if (!recording) {
        return null;
    }
    if (!following) {
        return waiting ? <Banner icon="target" big="À procura do GPS" small="Fica uns segundos a céu aberto." quiet /> : null;
    }
    if (!guidance) {
        return <Banner icon="target" big={waiting ? 'À procura do GPS' : 'À procura do trilho'} small="Fica uns segundos a céu aberto." quiet />;
    }
    if (guidance.offRoute) {
        return <Banner icon="warning" big={shortDistance(guidance.offset)} small="Estás fora do trilho. Vê no mapa como voltar." danger />;
    }
    if (guidance.finished) {
        return <Banner icon="flag" big="Chegaste!" small="Carrega em Pausa e depois em Terminar." />;
    }

    const { nextTurn } = guidance;
    if (nextTurn && nextTurn.distance < guidance.remaining) {
        return <Banner icon={nextTurn.angle < 0 ? 'left' : 'right'} big={shortDistance(nextTurn.distance)} small={turnText(nextTurn.angle)} />;
    }

    return <Banner icon="straight" big={shortDistance(guidance.remaining)} small="Segue em frente até ao fim" />;
}

function Banner({ icon, big, small, quiet = false, danger = false }: { icon: IconName; big: string; small: string; quiet?: boolean; danger?: boolean }) {
    const background = danger ? '#B3261E' : quiet ? colors.surface : colors.forest;
    const color = quiet ? colors.ink : '#FFFFFF';

    return (
        <Card style={{ borderRadius: 20 }}>
            <View accessibilityLiveRegion="polite" style={{ backgroundColor: background, paddingHorizontal: 16, paddingVertical: 12, flexDirection: 'row', gap: 14, alignItems: 'center' }}>
                <Icon name={icon} size={42} color={color} strokeWidth={2.6} />
                <View style={{ flex: 1 }}>
                    <Text size={quiet ? 20 : 28} weight="display" color={color}>{big}</Text>
                    <Text size={16} weight="semibold" color={color} style={{ lineHeight: 21 }}>{small}</Text>
                </View>
            </View>
        </Card>
    );
}

const styles = StyleSheet.create({
    panel: {
        backgroundColor: colors.surface, borderTopLeftRadius: 24, borderTopRightRadius: 24, marginTop: -16, paddingHorizontal: 16, paddingTop: 16, gap: 12,
        shadowColor: colors.ink, shadowOpacity: 0.12, shadowRadius: 14, shadowOffset: { width: 0, height: -6 }, elevation: 8,
    },
    next: { flexDirection: 'row', gap: 12, alignItems: 'center', backgroundColor: colors.background, borderRadius: 14, padding: 12 },
    alert: { flexDirection: 'row', gap: 10, alignItems: 'center', borderRadius: 16, paddingLeft: 14, paddingVertical: 4, backgroundColor: '#FBE7A6' },
    rain: { paddingVertical: 10, paddingRight: 14, backgroundColor: colors.surface },
});
