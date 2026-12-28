import { Inter_400Regular } from '@expo-google-fonts/inter/400Regular';
import { Inter_500Medium } from '@expo-google-fonts/inter/500Medium';
import { Inter_600SemiBold } from '@expo-google-fonts/inter/600SemiBold';
import { Inter_700Bold } from '@expo-google-fonts/inter/700Bold';
import { SpaceGrotesk_700Bold } from '@expo-google-fonts/space-grotesk/700Bold';
import { useFonts } from 'expo-font';
import { Stack } from 'expo-router';
import * as SplashScreen from 'expo-splash-screen';
import { StatusBar } from 'expo-status-bar';
import { useEffect } from 'react';
import { AppState } from 'react-native';

import { SessionProvider, useSession } from '@/lib/session';
import { colors } from '@/lib/theme';
import { recover } from '@/recording/recorder';
import { syncPending } from '@/recording/sync';

void SplashScreen.preventAutoHideAsync();

export default function RootLayout() {
    return (
        <SessionProvider>
            <Navigation />
        </SessionProvider>
    );
}

function Navigation() {
    const { user, refresh } = useSession();
    const [fontsLoaded, fontsError] = useFonts({
        Inter_400Regular, Inter_500Medium, Inter_600SemiBold, Inter_700Bold, SpaceGrotesk_700Bold,
    });
    const ready = user !== undefined && (fontsLoaded || fontsError !== null);
    const userId = user?.id;

    useEffect(() => {
        if (ready) {
            void SplashScreen.hideAsync();
        }
    }, [ready]);

    useEffect(() => {
        void recover();
    }, []);

    useEffect(() => {
        if (userId === undefined) {
            return;
        }

        void syncPending(userId).then(refresh);
        const subscription = AppState.addEventListener('change', (state) => {
            if (state === 'active') {
                void syncPending(userId).then(refresh);
            }
        });

        return () => subscription.remove();
    }, [userId, refresh]);

    if (!ready) {
        return null;
    }

    return (
        <>
            <StatusBar style="dark" />
            <Stack screenOptions={{ headerShown: false, contentStyle: { backgroundColor: colors.background } }}>
                {/* Ver, seguir e gravar não pedem conta: só guardar e partilhar. */}
                <Stack.Screen name="(tabs)" />
                <Stack.Screen name="comecar" options={{ presentation: 'transparentModal', animation: 'fade', contentStyle: { backgroundColor: 'transparent' } }} />
                <Stack.Screen name="perto" />
                <Stack.Screen name="trilho/[id]" />
                <Stack.Screen name="rota/[slug]" />
                <Stack.Screen name="sitio/[id]" />
                <Stack.Screen name="preparar" />
                <Stack.Screen name="copiloto" options={{ gestureEnabled: false, animation: 'fade' }} />
                <Stack.Screen name="resumo/[id]" options={{ gestureEnabled: false }} />
                <Stack.Screen name="juntar" />
                <Stack.Protected guard={user !== null}>
                    <Stack.Screen name="publicacao/[id]" />
                    <Stack.Screen name="avisos" />
                    <Stack.Screen name="conta" />
                </Stack.Protected>
                <Stack.Protected guard={user === null}>
                    <Stack.Screen name="entrar" />
                </Stack.Protected>
            </Stack>
        </>
    );
}
