import type { ReactNode } from 'react';
import { KeyboardAvoidingView, Modal, Platform, Pressable, ScrollView, StyleSheet, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { colors } from '@/lib/theme';

import { Icon, type IconName } from './icon';
import { IconButton, Text, Title, Touch } from './ui';

/** Painel que sobe de baixo. Tocar fora ou no botão de voltar fecha-o. */
export function Sheet({ open, title, onClose, children }: { open: boolean; title: string; onClose: () => void; children: ReactNode }) {
    return (
        <Modal visible={open} transparent animationType="fade" statusBarTranslucent navigationBarTranslucent onRequestClose={onClose}>
            <SheetBody title={title} onClose={onClose}>{children}</SheetBody>
        </Modal>
    );
}

/** O mesmo painel, para um ecrã aberto por cima de outro. */
export function SheetBody({ title, onClose, children }: { title: string; onClose: () => void; children: ReactNode }) {
    const insets = useSafeAreaInsets();

    return (
        <KeyboardAvoidingView style={{ flex: 1, justifyContent: 'flex-end' }} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
            <Pressable accessibilityLabel="Fechar" onPress={onClose} style={[StyleSheet.absoluteFill, { backgroundColor: 'rgba(15,26,20,0.45)' }]} />
            <View accessibilityViewIsModal style={styles.sheet}>
                <View style={styles.header}>
                    <View style={{ flex: 1 }}><Title size={21}>{title}</Title></View>
                    <IconButton icon="close" label="Fechar" onPress={onClose} />
                </View>
                <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ paddingHorizontal: 16, paddingBottom: insets.bottom + 20, gap: 12 }}>
                    {children}
                </ScrollView>
            </View>
        </KeyboardAvoidingView>
    );
}

/** Uma escolha grande, com ícone, do painel "Começar" e do "Criar". */
export function Choice({ icon, title, detail, onPress, main = false, disabled = false }: {
    icon: IconName; title: string; detail?: string | null; onPress: () => void; main?: boolean; disabled?: boolean;
}) {
    return (
        <Touch onPress={onPress} disabled={disabled} style={[styles.choice, main && { backgroundColor: colors.caminho, borderColor: colors.caminho }]}>
            <View style={[styles.icon, main && { backgroundColor: 'rgba(255,255,255,0.55)' }]}>
                <Icon name={icon} color={main ? colors.ink : colors.forest} />
            </View>
            <View style={{ flex: 1, gap: 2 }}>
                <Text size={16} weight="bold">{title}</Text>
                {detail ? <Text size={13} color={main ? colors.ink : colors.muted} style={{ lineHeight: 18 }}>{detail}</Text> : null}
            </View>
            <Icon name="chevron" size={18} color={main ? colors.ink : colors.muted} />
        </Touch>
    );
}

const styles = StyleSheet.create({
    sheet: { backgroundColor: colors.background, borderTopLeftRadius: 24, borderTopRightRadius: 24, maxHeight: '88%', overflow: 'hidden' },
    header: { flexDirection: 'row', alignItems: 'center', gap: 8, paddingLeft: 16, paddingRight: 8, paddingTop: 12, paddingBottom: 6 },
    choice: {
        flexDirection: 'row', alignItems: 'center', gap: 12, padding: 12, minHeight: 68, borderRadius: 16,
        backgroundColor: colors.surface, borderWidth: 1, borderColor: colors.line,
    },
    icon: { width: 44, height: 44, borderRadius: 12, backgroundColor: colors.chip, alignItems: 'center', justifyContent: 'center' },
});
