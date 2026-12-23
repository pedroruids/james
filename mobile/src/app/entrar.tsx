import * as Linking from 'expo-linking';
import { useState } from 'react';
import { KeyboardAvoidingView, Platform, ScrollView, StyleSheet, TextInput, View, type TextInputProps } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import Svg, { Path } from 'react-native-svg';

import { Logo } from '@/components/logo';
import { Button, ErrorText, Text } from '@/components/ui';
import { ApiError, errorMessage } from '@/lib/api';
import { API_URL } from '@/lib/config';
import { useSession } from '@/lib/session';
import { colors, fonts } from '@/lib/theme';

export default function SignIn() {
    const insets = useSafeAreaInsets();
    const { signIn } = useSession();
    const [email, setEmail] = useState('');
    const [password, setPassword] = useState('');
    const [code, setCode] = useState('');
    const [needsCode, setNeedsCode] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [loading, setLoading] = useState(false);

    const submit = async () => {
        setLoading(true);
        setError(null);
        try {
            await signIn(email, password, needsCode ? code : undefined);
        } catch (e) {
            const twoFactor = e instanceof ApiError && e.body.two_factor === true;
            // O primeiro pedido de código não é um erro.
            setError(twoFactor && !needsCode ? null : errorMessage(e));
            setNeedsCode(needsCode || twoFactor);
            setLoading(false);
        }
    };

    return (
        <KeyboardAvoidingView style={{ flex: 1, backgroundColor: colors.background }} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
            <Contours />
            <ScrollView keyboardShouldPersistTaps="handled"
                contentContainerStyle={[styles.page, { paddingTop: insets.top + 72, paddingBottom: insets.bottom + 24 }]}>
                <View style={{ alignItems: 'center', gap: 10 }}>
                    <Logo size={92} />
                    <Text size={44} weight="display" color={colors.forest}>james</Text>
                    <Text size={16} color={colors.muted} style={{ textAlign: 'center', lineHeight: 23, maxWidth: 270 }}>
                        Trilhos novos, os teus percursos e o que há à tua volta.
                    </Text>
                </View>

                <View style={{ gap: 12 }}>
                    <Field label="Email" value={email} onChangeText={setEmail} placeholder="nome@exemplo.pt"
                        keyboardType="email-address" autoCapitalize="none" autoCorrect={false} autoComplete="email" textContentType="username" />
                    <Field label="Palavra-passe" value={password} onChangeText={setPassword} secureTextEntry
                        autoComplete="current-password" textContentType="password" onSubmitEditing={() => void submit()} />
                    {needsCode && (
                        <Field label="Código da app de autenticação" value={code} onChangeText={setCode} autoFocus
                            autoCapitalize="none" autoComplete="one-time-code" textContentType="oneTimeCode" onSubmitEditing={() => void submit()} />
                    )}
                    <ErrorText>{error}</ErrorText>
                    <Button title="Entrar" onPress={() => void submit()} loading={loading}
                        disabled={!email.trim() || !password || (needsCode && !code.trim())} />
                    <View style={{ flexDirection: 'row', justifyContent: 'space-between' }}>
                        <Button title="Criar conta" kind="plain" small style={{ paddingHorizontal: 0 }}
                            onPress={() => void Linking.openURL(`${API_URL}/register`)} />
                        <Button title="Esqueci-me da palavra-passe" kind="plain" small style={{ paddingHorizontal: 0 }}
                            onPress={() => void Linking.openURL(`${API_URL}/forgot-password`)} />
                    </View>
                </View>
            </ScrollView>
        </KeyboardAvoidingView>
    );
}

function Field({ label, ...props }: TextInputProps & { label: string }) {
    return (
        <View style={{ gap: 6 }}>
            <Text size={13} weight="bold" color={colors.muted}>{label}</Text>
            <TextInput accessibilityLabel={label} placeholderTextColor="#7A857E" {...props} style={styles.input} />
        </View>
    );
}

function Contours() {
    return (
        <Svg style={StyleSheet.absoluteFill} viewBox="0 0 390 844" preserveAspectRatio="xMidYMid slice" width="100%" height="100%">
            {[60, 120, 190, 270, 360].map((y, i) => (
                <Path key={y} d={`M-20 ${y}C${80 - i * 8} ${y - 34} ${170 + i * 10} ${y + 40} 270 ${y - 6}S380 ${y - 44} 420 ${y - 26}`}
                    stroke={colors.line} strokeWidth={1.4} fill="none" />
            ))}
        </Svg>
    );
}

const styles = StyleSheet.create({
    page: { flexGrow: 1, paddingHorizontal: 24, justifyContent: 'space-between', gap: 40, width: '100%', maxWidth: 480, alignSelf: 'center' },
    input: {
        borderWidth: 1, borderColor: colors.border, borderRadius: 14, backgroundColor: colors.surface, minHeight: 50,
        paddingHorizontal: 14, fontFamily: fonts.regular, fontSize: 16, color: colors.ink,
    },
});
