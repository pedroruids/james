import Constants from 'expo-constants';
import * as Linking from 'expo-linking';
import { useState } from 'react';
import { ScrollView, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { Button, Card, Label, LinkRow, SwitchRow, Text, TopBar } from '@/components/ui';
import { API_URL } from '@/lib/config';
import { useSession } from '@/lib/session';
import { updateSettings, useSettings } from '@/lib/settings';
import { colors } from '@/lib/theme';
import { useRecorder } from '@/recording/recorder';
import { useUnsent } from '@/recording/sync';

export default function Settings() {
    const insets = useSafeAreaInsets();
    const { user, signOut } = useSession();
    const settings = useSettings();
    const recording = useRecorder().activity !== null;
    const unsent = useUnsent().filter((a) => a.userId === user?.id).length;
    const [confirming, setConfirming] = useState(false);
    const [leaving, setLeaving] = useState(false);

    return (
        <View style={{ flex: 1 }}>
            <TopBar title="Definições" />
            <ScrollView contentContainerStyle={{ paddingHorizontal: 16, paddingBottom: insets.bottom + 28, gap: 10 }}>
                <Label style={{ marginTop: 6 }}>Co-piloto</Label>
                <Card>
                    <SwitchRow title="Avisos por voz" value={settings.voice} onChange={(voice) => updateSettings({ voice })} />
                    <SwitchRow title="Subidas e última água" detail="Antes de começarem, com a distância" value={settings.climbs} onChange={(climbs) => updateSettings({ climbs })} />
                    <SwitchRow title="Manter o ecrã ligado" detail="Durante a gravação. Gasta mais bateria" value={settings.keepAwake} onChange={(keepAwake) => updateSettings({ keepAwake })} last />
                </Card>
                <Label style={{ marginTop: 10 }}>Conta</Label>
                <Card>
                    <LinkRow icon="me" title="Nome e email" detail={user?.email} onPress={() => void Linking.openURL(`${API_URL}/settings/profile`)} />
                    <LinkRow icon="lock" title="Palavra-passe e segurança" detail="Abre no site" onPress={() => void Linking.openURL(`${API_URL}/settings/security`)} last />
                </Card>
                {confirming ? (
                    <Card style={{ padding: 14, gap: 12 }}>
                        <Text style={{ lineHeight: 21 }}>
                            {unsent > 0
                                ? 'Tens percursos por enviar. Ficam neste telemóvel e seguem quando voltares a entrar com esta conta. Queres sair?'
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
