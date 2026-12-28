import { useState } from 'react';
import { View } from 'react-native';

import { errorMessage } from '@/lib/api';
import { shareCourse } from '@/lib/course-file';
import { colors } from '@/lib/theme';

import { Sheet } from './sheet';
import { Button, Card, ErrorText, Segmented, Text } from './ui';

/** Passos curtos de cada marca, a partir do telemóvel (iguais aos do site, `lib/devices.ts`). */
const DEVICES = [
    {
        value: 'karoo', label: 'Karoo', steps: [
            'Envia o ficheiro para o computador, ou guarda-o nos teus ficheiros.',
            'Entra em dashboard.hammerhead.io, carrega em Add e em Import, e escolhe o ficheiro.',
            'No Karoo, abre Rotas e sincroniza.',
        ],
    },
    {
        value: 'garmin', label: 'Garmin', steps: [
            'Escolhe a app Garmin Connect na lista.',
            'Escolhe o tipo de percurso e guarda.',
            'No percurso, escolhe "Enviar para o dispositivo" e sincroniza.',
        ],
    },
    {
        value: 'wahoo', label: 'Wahoo', steps: [
            'Escolhe a app Wahoo na lista e aceita importar.',
            'Vai a Explore, My Collection, My Routes e escolhe a rota.',
            'Carrega em "Send to ELEMNT".',
        ],
    },
    { value: 'other', label: 'Outro', steps: ['Escolhe na lista a app do teu aparelho, ou guarda o ficheiro.'] },
] as const;

type Device = (typeof DEVICES)[number]['value'];

/** Enviar para o dispositivo: o ficheiro e o que fazer com ele. `path` é o recurso na API. */
export function DeviceSheet({ open, onClose, path, name }: { open: boolean; onClose: () => void; path: string; name: string }) {
    const [device, setDevice] = useState<Device>('karoo');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const send = async () => {
        setBusy(true);
        setError(null);
        try {
            await shareCourse(path, name, 'gpx');
        } catch (e) {
            setError(errorMessage(e));
        }
        setBusy(false);
    };

    return (
        <Sheet open={open} title="Enviar para o dispositivo" onClose={onClose}>
            <Text size={14} color={colors.muted}>{name}</Text>
            <Segmented label="Dispositivo" value={device} onChange={setDevice} options={DEVICES.map(({ value, label }) => ({ value, label }))} />
            <Card style={{ padding: 14, gap: 10 }}>
                {DEVICES.find((d) => d.value === device)!.steps.map((step, i) => (
                    <View key={step} style={{ flexDirection: 'row', gap: 10 }}>
                        <Text size={14} weight="bold" color={colors.forest}>{i + 1}</Text>
                        <Text size={14} style={{ flex: 1, lineHeight: 20 }}>{step}</Text>
                    </View>
                ))}
            </Card>
            <ErrorText>{error}</ErrorText>
            <Button title="Partilhar o ficheiro GPX" icon="share" loading={busy} onPress={() => void send()} />
        </Sheet>
    );
}
