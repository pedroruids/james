import { useRouter } from 'expo-router';
import { Tabs } from 'expo-router/js-tabs';
import type { ComponentProps } from 'react';
import { StyleSheet, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { Icon } from '@/components/icon';
import { Text, Touch } from '@/components/ui';
import { TABS } from '@/lib/tabs';
import { colors } from '@/lib/theme';
import { useRecorder } from '@/recording/recorder';

export default function TabsLayout() {
    return (
        <Tabs screenOptions={{ headerShown: false, sceneStyle: { backgroundColor: colors.background } }} tabBar={(props) => <TabBar {...props} />}>
            {TABS.filter((tab) => tab !== 'record').map((tab) => <Tabs.Screen key={tab.name} name={tab.name} />)}
        </Tabs>
    );
}

type TabBarProps = Parameters<NonNullable<ComponentProps<typeof Tabs>['tabBar']>>[0];

function TabBar({ state, navigateToTab }: TabBarProps) {
    const insets = useSafeAreaInsets();
    const router = useRouter();
    const { activity } = useRecorder();
    const recording = activity !== null;

    return (
        <View accessibilityRole="tablist" style={[styles.bar, { paddingBottom: Math.max(insets.bottom, 8) }]}>
            {TABS.map((tab) => {
                if (tab === 'record') {
                    return (
                        <Touch key="record" accessibilityLabel={recording ? 'Voltar à gravação' : 'Começar'} style={styles.tab}
                            onPress={() => router.push(recording ? '/copiloto' : '/comecar')}>
                            <View style={[styles.record, recording && { backgroundColor: colors.recording }]}>
                                <Icon name="record" size={24} strokeWidth={2.2} />
                            </View>
                            <Text size={11} weight="bold" style={{ marginTop: 27 }}>{activity === null ? 'Começar' : activity.status === 'paused' ? 'Em pausa' : 'A gravar'}</Text>
                        </Touch>
                    );
                }

                const route = state.routes.find((r) => r.name === tab.name);
                const active = route !== undefined && state.routes[state.index]?.key === route.key;
                const color = active ? colors.forest : colors.muted;

                return (
                    <Touch key={tab.name} accessibilityRole="tab" accessibilityState={{ selected: active }} style={styles.tab}
                        onPress={() => route && navigateToTab(route.key)}>
                        <Icon name={tab.icon} color={color} />
                        <Text size={11} weight={active ? 'bold' : 'medium'} color={color}>{tab.label}</Text>
                    </Touch>
                );
            })}
        </View>
    );
}

const styles = StyleSheet.create({
    bar: { flexDirection: 'row', backgroundColor: colors.surface, borderTopWidth: 1, borderTopColor: colors.line, paddingTop: 8 },
    tab: { flex: 1, minHeight: 46, alignItems: 'center', justifyContent: 'center', gap: 3 },
    record: {
        position: 'absolute', top: -30, width: 56, height: 56, borderRadius: 28, backgroundColor: colors.caminho,
        borderWidth: 4, borderColor: colors.surface, alignItems: 'center', justifyContent: 'center',
    },
});
