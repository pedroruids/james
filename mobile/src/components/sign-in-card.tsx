import { useRouter } from 'expo-router';

import { colors } from '@/lib/theme';

import { Button, Card, Text } from './ui';

/** Aparece onde é preciso conta. Depois de entrar volta-se ao mesmo ecrã. */
export function SignInCard({ text }: { text: string }) {
    const router = useRouter();

    return (
        <Card style={{ padding: 16, gap: 12 }}>
            <Text style={{ lineHeight: 21 }} color={colors.text}>{text}</Text>
            <Button title="Entrar" small onPress={() => router.push('/entrar')} />
        </Card>
    );
}
