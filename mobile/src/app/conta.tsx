import Constants from 'expo-constants';
import * as Linking from 'expo-linking';
import { useState } from 'react';
import { ScrollView, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { Avatar, Button, Card, Label, LinkRow, SwitchRow, Text, Title, TopBar } from '@/components/ui';
import { API_URL } from '@/lib/config';
import { climb, plural, wholeKm } from '@/lib/format';
import { useSession } from '@/lib/session';
import { updateSettings, useSettings } from '@/lib/settings';
import { colors } from '@/lib/theme';
import { useOutbox } from '@/recording/outbox';
import { useRecorder } from '@/recording/recorder';
import { useUnsent } from '@/recording/sync';

const site = (path: string) => () => void Linking.openURL(`${API_URL}${path}`);

export default function Account() {
    const insets = useSafeAreaInsets();
    const { user, signOut } = useSession();
    const settings = useSettings();
    const recording = useRecorder().activity !== null;
    const recordings = useUnsent().filter((a) => a.userId === user?.id).length;
    const posts = useOutbox().filter((p) => p.userId === user?.id).length;
    const [confirming, setConfirming] = useState(false);
    const [leaving, setLeaving] = useState(false);

    if (!user) {
        return null;
    }

    return (
        <View style={{ flex: 1 }}>
            <TopBar title="A minha conta" />
            <ScrollView contentContainerStyle={{ paddingHorizontal: 16, paddingBottom: insets.bottom + 28, gap: 10 }}>
                <View style={{ flexDirection: 'row', alignItems: 'center', gap: 12, marginVertical: 6 }}>
                    <Avatar name={user.name} mine size={54} />
                    <View style={{ flex: 1, gap: 2 }}>
                        <Title size={22}>{user.name}</Title>
                        <Text size={14} color={colors.muted}>
                            {plural(user.stats.tracks, 'trilho', 'trilhos')} · {plural(user.stats.itineraries, 'rota', 'rotas')} · {wholeKm(user.stats.distance_m)} · {climb(user.stats.elevation_gain_m)}
                        </Text>
                    </View>
                </View>
                <Label style={{ marginTop: 6 }}>Durante a gravação</Label>
                <Card>
                    <SwitchRow title="Avisos por voz" detail="Viragens e saídas do trilho" value={settings.voice} onChange={(voice) => updateSettings({ voice })} />
                    <SwitchRow title="Subidas e última água" detail="Antes de começarem, com a distância" value={settings.climbs} onChange={(climbs) => updateSettings({ climbs })} />
                    <SwitchRow title="Pausa automática" detail="Parado mais de um minuto não conta como tempo a andar" value={settings.autoPause} onChange={(autoPause) => updateSettings({ autoPause })} />
                    <SwitchRow title="Manter o ecrã ligado" detail="Gasta mais bateria" value={settings.keepAwake} onChange={(keepAwake) => updateSettings({ keepAwake })} last />
                </Card>
                <Label style={{ marginTop: 10 }}>Conta</Label>
                <Card>
                    <LinkRow icon="upload" title="Importar do Strava" detail="Abre no site" onPress={site('/tracks/importar/strava')} />
                    <LinkRow icon="me" title="Nome e email" detail={user.email} onPress={site('/settings/profile')} />
                    <LinkRow icon="lock" title="Palavra-passe e segurança" detail="Abre no site" onPress={site('/settings/security')} last />
                </Card>
                {confirming ? (
                    <Card style={{ padding: 14, gap: 12 }}>
                        <Text style={{ lineHeight: 21 }}>
                            {recordings + posts > 0
                                ? 'Tens coisas por enviar. Ficam neste telemóvel e seguem quando voltares a entrar com esta conta. Queres sair?'
                                : 'Queres sair da tua conta neste telemóvel?'}
                        </Text>
                        <View style={{ flexDirection: 'row', gap: 10 }}>
                            <Button title="Ficar" kind="outline" small style={{ flex: 1 }} onPress={() => setConfirming(false)} />
                            <Button title="Sair" small loading={leaving} style={{ flex: 1 }} onPress={() => {
                                setLeaving(true);
                                void signOut();
                            }} />
                        </View>
                    </Card>
                ) : <Button title="Sair" kind="danger" disabled={recording} onPress={() => setConfirming(true)} />}
                {recording && <Text size={13} color={colors.muted} style={{ textAlign: 'center' }}>Termina a gravação antes de sair.</Text>}
                <Text size={12} color={colors.muted} style={{ textAlign: 'center' }}>james {Constants.expoConfig?.version}</Text>
            </ScrollView>
        </View>
    );
}
