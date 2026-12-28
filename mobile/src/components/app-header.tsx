import { useRouter } from 'expo-router';
import { View } from 'react-native';

import { useSession } from '@/lib/session';
import { colors } from '@/lib/theme';

import { Logo } from './logo';
import { Avatar, Button, IconButton, Text, Touch } from './ui';

/** Topo dos separadores: o nome da app, os avisos e a conta (ou "Entrar"). */
export function AppHeader() {
    const router = useRouter();
    const { user } = useSession();

    return (
        <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8, minHeight: 44 }}>
            <Logo size={30} />
            <Text size={22} weight="display" color={colors.forest} style={{ flex: 1 }}>james</Text>
            {user ? (
                <>
                    <View>
                        <IconButton icon="bell" label={`Avisos, ${user.unread_notifications} por ler`} onPress={() => router.push('/avisos')} />
                        {user.unread_notifications > 0 && (
                            <View pointerEvents="none" style={{
                                position: 'absolute', top: 3, right: 1, minWidth: 18, height: 18, borderRadius: 9, paddingHorizontal: 4,
                                backgroundColor: colors.variant, alignItems: 'center', justifyContent: 'center',
                            }}>
                                <Text size={11} weight="bold" color="#FFFFFF">{Math.min(99, user.unread_notifications)}</Text>
                            </View>
                        )}
                    </View>
                    <Touch accessibilityLabel="A minha conta" onPress={() => router.push('/conta')} style={{ minWidth: 44, minHeight: 44, alignItems: 'center', justifyContent: 'center' }}>
                        <Avatar name={user.name} mine />
                    </Touch>
                </>
            ) : <Button title="Entrar" kind="outline" small onPress={() => router.push('/entrar')} />}
        </View>
    );
}
