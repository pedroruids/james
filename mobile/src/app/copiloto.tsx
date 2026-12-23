import { useKeepAwake } from 'expo-keep-awake';
import { Redirect, useRouter } from 'expo-router';
import { StatusBar } from 'expo-status-bar';
import { useEffect, useMemo, useState, type ReactNode } from 'react';
import { ScrollView, StyleSheet, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { Icon, type IconName } from '@/components/icon';
import { ElevationProfile } from '@/components/profile';
import { Text, Touch } from '@/components/ui';
import { turnText, type Guidance } from '@/lib/copilot';
import { clock, hour, km, shortDistance, thousands } from '@/lib/format';
import { updateSettings, useSettings } from '@/lib/settings';
import { colors, poiColor } from '@/lib/theme';
import { activeSeconds } from '@/recording/accumulate';
import { dismissAlert, finish, followedRoute, pause, resume, useRecorder } from '@/recording/recorder';
import { unsentChanged } from '@/recording/sync';

export default function Copilot() {
    const router = useRouter();
    const insets = useSafeAreaInsets();
    const { activity, guidance, alert, position } = useRecorder();
    const settings = useSettings();
    const [now, setNow] = useState(() => Date.now());
    const [error, setError] = useState<string | null>(null);
    const [hint, setHint] = useState(false);
    const [ending, setEnding] = useState(false);
    const recording = activity?.status === 'recording';
    const activityId = activity?.id;
    const route = useMemo(() => (activityId ? followedRoute() : null), [activityId]);
    const line = route?.line;

    useEffect(() => {
        const timer = setInterval(() => setNow(Date.now()), 1000);

        return () => clearInterval(timer);
    }, []);

    if (!activity) {
        // Ao terminar, quem muda de ecrã é o `end`.
        return ending ? null : <Redirect href="/" />;
    }

    const seconds = activeSeconds(activity, now);
    const speed = seconds > 30 ? (activity.distance / seconds) * 3.6 : null;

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
        <View style={{ flex: 1, backgroundColor: colors.night, paddingTop: insets.top + 6 }}>
            <StatusBar style="light" />
            {settings.keepAwake && <KeepAwake />}
            <View style={styles.header}>
                <View style={{ width: 10, height: 10, borderRadius: 5, backgroundColor: recording ? colors.recording : colors.nightMuted }} />
                <Text size={14} weight="semibold" color={colors.nightText}>{recording ? 'A gravar' : 'Em pausa'}</Text>
                <Touch onPress={() => router.dismissTo('/')} style={{ marginLeft: 'auto', minHeight: 44, justifyContent: 'center' }}>
                    <Text size={14} weight="semibold" color={colors.caminho}>Mapa e à minha volta</Text>
                </Touch>
            </View>

            <ScrollView contentContainerStyle={{ paddingHorizontal: 16, paddingBottom: 16, gap: 10 }}>
                {route && <Instruction guidance={guidance} waiting={position === null} recording={recording} />}
                {!route && position === null && recording && (
                    <Banner icon="target" big="À procura do GPS" small="Fica uns segundos a céu aberto." quiet />
                )}

                <View style={styles.row}>
                    <Metric label="Distância" value={km(activity.distance)} />
                    <Metric label="Tempo" value={clock(seconds)} />
                </View>
                <View style={styles.row}>
                    {route ? (
                        <>
                            <Metric label="Falta · chegada" small value={guidance
                                ? `${km(guidance.remaining)} · ${hour(new Date(now + guidance.eta * 1000))}` : km(route.length)} />
                            <Metric label="Subida que falta" small value={guidance ? `↑ ${thousands(Math.round(guidance.climbLeft))} m` : '…'} />
                        </>
                    ) : (
                        <>
                            <Metric label="Velocidade média" small value={speed === null ? '…' : `${speed.toFixed(1).replace('.', ',')} km/h`} />
                            <Metric label="Subida" small value={`↑ ${thousands(Math.round(activity.gain))} m`} />
                        </>
                    )}
                </View>

                {line && (
                    <View style={[styles.card, { gap: 6 }]}>
                        <Text size={13} color={colors.nightMuted}>Perfil até ao fim</Text>
                        <ElevationProfile line={line} height={80} along={guidance?.along ?? activity.along} dark />
                    </View>
                )}

                {alert && (alert.kind === 'climb' || alert.kind === 'back' || alert.kind === 'end') && (
                    <View accessibilityRole="alert" style={styles.alert}>
                        <Icon name={alert.kind === 'climb' ? 'warning' : 'flag'} color={colors.caminho} />
                        <Text color={colors.nightText} style={{ flex: 1, lineHeight: 21 }}>{alert.text}</Text>
                        <Touch accessibilityLabel="Fechar aviso" onPress={dismissAlert} style={{ width: 44, height: 44, alignItems: 'center', justifyContent: 'center', margin: -10 }}>
                            <Icon name="close" size={18} color={colors.caminho} />
                        </Touch>
                    </View>
                )}

                {guidance?.nextPoi && !guidance.offRoute && (
                    <View style={[styles.card, { flexDirection: 'row', gap: 12, alignItems: 'center' }]}>
                        <View style={{ width: 12, height: 12, borderRadius: 6, backgroundColor: poiColor(guidance.nextPoi.group, guidance.nextPoi.category) }} />
                        <View style={{ flex: 1 }}>
                            <Text size={12} color={colors.nightMuted}>A seguir no caminho · {guidance.nextPoi.categoryName}</Text>
                            <Text weight="semibold" color={colors.nightText} numberOfLines={1}>{guidance.nextPoi.name}</Text>
                        </View>
                        <Text weight="bold" color={colors.nightText}>{shortDistance(guidance.nextPoi.distance)}</Text>
                    </View>
                )}
            </ScrollView>

            <View style={{ paddingHorizontal: 16, paddingBottom: insets.bottom + 12, gap: 10 }}>
                {error && <Text accessibilityRole="alert" size={14} color={colors.recording} style={{ textAlign: 'center' }}>{error}</Text>}
                <View style={{ flexDirection: 'row', gap: 12, alignItems: 'center' }}>
                    {route && (
                        <Touch accessibilityLabel={settings.voice ? 'Desligar a voz' : 'Ligar a voz'} onPress={() => updateSettings({ voice: !settings.voice })} style={styles.round}>
                            <Icon name={settings.voice ? 'voice' : 'mute'} color={colors.nightText} />
                        </Touch>
                    )}
                    <Touch onPress={() => void toggle()} style={[styles.pause, !recording && { backgroundColor: colors.caminho }]}>
                        <Text size={18} weight="bold">{recording ? 'Pausa' : 'Retomar'}</Text>
                    </Touch>
                    <Touch accessibilityLabel="Terminar: manter premido" delayLongPress={800} disabled={ending} onPress={() => setHint(true)} onLongPress={() => void end()}
                        style={[styles.round, { backgroundColor: '#3A1812', borderColor: '#7A3326' }]}>
                        <View style={{ width: 18, height: 18, borderRadius: 3, backgroundColor: colors.recording }} />
                    </Touch>
                </View>
                <Text size={13} weight={hint ? 'bold' : 'regular'} color={hint ? colors.caminho : colors.nightMuted} style={{ textAlign: 'center' }}>
                    Mantém premido o botão vermelho para terminar
                </Text>
            </View>
        </View>
    );
}

function KeepAwake() {
    useKeepAwake();

    return null;
}

/** O que fazer agora: a única coisa a ler de relance. */
function Instruction({ guidance, waiting, recording }: { guidance: Guidance | null; waiting: boolean; recording: boolean }): ReactNode {
    if (!recording) {
        return <Banner icon="straight" big="Em pausa" small="O co-piloto volta quando retomares." quiet />;
    }
    if (!guidance) {
        return <Banner icon="target" big={waiting ? 'À procura do GPS' : 'À procura do trilho'} small="Fica uns segundos a céu aberto." quiet />;
    }
    if (guidance.offRoute) {
        return <Banner icon="warning" big={shortDistance(guidance.offset)} small="Estás fora do trilho. Vê o mapa para voltar." danger />;
    }
    if (guidance.finished) {
        return <Banner icon="flag" big="Chegaste!" small="Mantém premido o botão vermelho para terminar." />;
    }

    const { nextTurn } = guidance;
    if (nextTurn && nextTurn.distance < guidance.remaining) {
        return <Banner icon={nextTurn.angle < 0 ? 'left' : 'right'} big={shortDistance(nextTurn.distance)} small={turnText(nextTurn.angle)} />;
    }

    return <Banner icon="straight" big={shortDistance(guidance.remaining)} small="Segue em frente até ao fim" />;
}

function Banner({ icon, big, small, quiet = false, danger = false }: { icon: IconName; big: string; small: string; quiet?: boolean; danger?: boolean }) {
    const background = danger ? colors.recording : quiet ? colors.nightCard : colors.caminho;
    const color = quiet ? colors.nightText : colors.ink;

    return (
        <View accessibilityLiveRegion="polite" style={{ backgroundColor: background, borderRadius: 20, padding: 16, flexDirection: 'row', gap: 16, alignItems: 'center' }}>
            <Icon name={icon} size={46} color={color} strokeWidth={2.6} />
            <View style={{ flex: 1 }}>
                <Text size={quiet ? 22 : 30} weight="display" color={color}>{big}</Text>
                <Text size={16} weight="semibold" color={color} style={{ lineHeight: 21 }}>{small}</Text>
            </View>
        </View>
    );
}

function Metric({ label, value, small = false }: { label: string; value: string; small?: boolean }) {
    return (
        <View style={[styles.card, { flex: 1, gap: 2 }]}>
            <Text size={13} color={colors.nightMuted}>{label}</Text>
            <Text size={small ? 20 : 30} weight="display" color={colors.nightText} numberOfLines={1} adjustsFontSizeToFit>{value}</Text>
        </View>
    );
}

const styles = StyleSheet.create({
    header: { flexDirection: 'row', alignItems: 'center', gap: 8, paddingHorizontal: 18, minHeight: 44 },
    row: { flexDirection: 'row', gap: 10 },
    card: { backgroundColor: colors.nightCard, borderRadius: 16, padding: 14 },
    alert: { flexDirection: 'row', gap: 12, borderRadius: 16, padding: 14, backgroundColor: '#3A2A00', borderWidth: 1.5, borderColor: colors.caminho },
    round: { width: 58, height: 58, borderRadius: 29, borderWidth: 1.5, borderColor: colors.nightBorder, backgroundColor: colors.nightCard, alignItems: 'center', justifyContent: 'center' },
    pause: { flex: 1, minHeight: 58, borderRadius: 29, backgroundColor: colors.nightText, alignItems: 'center', justifyContent: 'center' },
});
