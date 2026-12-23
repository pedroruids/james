import * as Location from 'expo-location';
import * as Linking from 'expo-linking';
import { useRouter } from 'expo-router';
import { useCallback, useEffect, useState } from 'react';
import { ScrollView, StyleSheet, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { ElevationProfile } from '@/components/profile';
import { Button, Card, Chip, ErrorText, Label, SwitchRow, Text, Title, TopBar } from '@/components/ui';
import { errorMessage } from '@/lib/api';
import { travelTime } from '@/lib/copilot';
import { downloadPois, useFollow, type Follow } from '@/lib/follow';
import { climb, duration, hour, km, plural } from '@/lib/format';
import { useMe } from '@/lib/session';
import { updateSettings, useSettings } from '@/lib/settings';
import { activities, colors, modeOf } from '@/lib/theme';
import { getRecorder, start } from '@/recording/recorder';

export default function Prepare() {
    const router = useRouter();
    const insets = useSafeAreaInsets();
    const me = useMe();
    const follow = useFollow();
    const settings = useSettings();
    const [activity, setActivity] = useState(follow?.activityType ?? 'hiking');
    const [starting, setStarting] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [denied, setDenied] = useState(false);
    const mode = modeOf(activity);

    const begin = async (route: Follow | null) => {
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
            if (!getRecorder().activity) {
                const now = new Date();
                const label = activities.find((a) => a.value === activity)?.label ?? 'Percurso';
                await start({
                    userId: me.id, activityType: activity, mode, follow: route,
                    name: route?.name ?? `${label}, ${now.getDate()}/${now.getMonth() + 1} às ${hour(now)}`,
                });
            }
            router.replace('/copiloto');
        } catch {
            setError('Não consegui ligar o GPS. Confirma que a localização do telemóvel está ligada e tenta outra vez.');
            setStarting(false);
        }
    };

    return (
        <View style={{ flex: 1 }}>
            <TopBar title={follow ? 'Preparar saída' : 'Gravar'} />
            <ScrollView contentContainerStyle={{ paddingHorizontal: 16, paddingBottom: 20, gap: 12 }}>
                {follow ? <Stage follow={follow} mode={mode} /> : (
                    <Text size={14} color={colors.muted} style={{ lineHeight: 20 }}>
                        Grava o teu percurso livremente. Para teres o co-piloto, escolhe primeiro um trilho ou uma rota em Explorar.
                    </Text>
                )}

                <Label style={{ marginTop: 4 }}>Como vais</Label>
                <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>
                    {activities.map((a) => <Chip key={a.value} label={a.label} selected={activity === a.value} onPress={() => setActivity(a.value)} />)}
                </View>

                {follow && (
                    <>
                        <Offline key={follow.trackId} follow={follow} />
                        <Label style={{ marginTop: 4 }}>O co-piloto avisa-te</Label>
                        <Card>
                            <SwitchRow title="Por voz" detail="Viragens e saídas do trilho, também com o ecrã desligado" value={settings.voice} onChange={(voice) => updateSettings({ voice })} />
                            <SwitchRow title="Subidas e última água" detail="Antes de começarem, com a distância" value={settings.climbs} onChange={(climbs) => updateSettings({ climbs })} last />
                        </Card>
                    </>
                )}
                <Card>
                    <SwitchRow title="Manter o ecrã ligado" detail="Gasta mais bateria. A gravação continua com ele desligado" value={settings.keepAwake} onChange={(keepAwake) => updateSettings({ keepAwake })} last />
                </Card>
            </ScrollView>
            <View style={[styles.bottom, { paddingBottom: insets.bottom + 10 }]}>
                <ErrorText>{error}</ErrorText>
                {denied && <Button title="Abrir as definições do telemóvel" kind="outline" small onPress={() => void Linking.openSettings()} />}
                <Button title={follow ? 'Começar' : 'Começar a gravar'} kind="go" loading={starting} onPress={() => void begin(follow)} />
                {follow && <Button title="Gravar sem seguir o trilho" kind="plain" small disabled={starting} onPress={() => void begin(null)} />}
            </View>
        </View>
    );
}

function Stage({ follow, mode }: { follow: Follow; mode: 'foot' | 'bike' }) {
    const { distance, gain } = follow;

    return (
        <View style={{ backgroundColor: colors.forest, borderRadius: 20, overflow: 'hidden' }}>
            <View style={{ padding: 16, paddingBottom: 6, gap: 5 }}>
                {follow.context && <Label color={colors.onForest}>{follow.context}</Label>}
                <Title size={23} color="#FFFFFF">{follow.name}</Title>
                <Text size={14} color="#FFFFFF">{km(distance)} · {climb(gain)} · {duration(travelTime(distance, gain, mode))}</Text>
            </View>
            <ElevationProfile line={follow.line} height={64} dark />
        </View>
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
