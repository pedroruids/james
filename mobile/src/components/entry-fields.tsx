import { Image } from 'expo-image';
import * as ImagePicker from 'expo-image-picker';
import { useState } from 'react';
import { StyleSheet, TextInput, View } from 'react-native';

import type { Draft } from '@/lib/draft';
import { colors, fonts } from '@/lib/theme';
import type { PoiCategory } from '@/lib/types';
import { useApi } from '@/lib/use-api';

import { Button, Chip, ErrorText, IconButton, Text } from './ui';

/** Escrever, juntar uma foto e, se se souber onde se está, marcar um sítio. */
export function EntryFields({ value, onChange, placeholder, canPlace = false }: {
    value: Draft; onChange: (draft: Draft) => void; placeholder: string; canPlace?: boolean;
}) {
    const [error, setError] = useState<string | null>(null);
    const [choosing, setChoosing] = useState(false);

    const pick = async (from: 'camera' | 'library') => {
        setError(null);
        setChoosing(false);
        try {
            if (from === 'camera' && !(await ImagePicker.requestCameraPermissionsAsync()).granted) {
                setError('Para tirar fotos, autoriza a câmara nas definições do telemóvel.');

                return;
            }
            const options: ImagePicker.ImagePickerOptions = { mediaTypes: ['images'], quality: 0.6 };
            const result = await (from === 'camera' ? ImagePicker.launchCameraAsync(options) : ImagePicker.launchImageLibraryAsync(options));
            if (!result.canceled) {
                onChange({ ...value, photoUri: result.assets[0].uri });
            }
        } catch {
            setError('Não consegui abrir a foto. Tenta outra vez.');
        }
    };

    return (
        <View style={{ gap: 10 }}>
            <TextInput accessibilityLabel={placeholder} placeholder={placeholder} placeholderTextColor="#5F6B64" multiline maxLength={5000}
                value={value.text} onChangeText={(text) => onChange({ ...value, text })} style={[styles.input, { minHeight: 88 }]} />
            {value.photoUri && (
                <View>
                    <Image source={{ uri: value.photoUri }} accessibilityLabel="Foto escolhida" contentFit="cover" style={styles.photo} />
                    <View style={{ position: 'absolute', top: 8, right: 8 }}>
                        <IconButton icon="close" label="Tirar a foto" floating onPress={() => onChange({ ...value, photoUri: null })} />
                    </View>
                </View>
            )}
            {value.place && <PlaceFields value={value} onChange={onChange} />}
            {choosing ? (
                <View style={{ flexDirection: 'row', gap: 8 }}>
                    <Button title="Tirar foto" icon="camera" kind="outline" small style={{ flex: 1 }} onPress={() => void pick('camera')} />
                    <Button title="Escolher" kind="outline" small style={{ flex: 1 }} onPress={() => void pick('library')} />
                </View>
            ) : (
                <View style={{ flexDirection: 'row', gap: 8 }}>
                    {!value.photoUri && <Button title="Foto" icon="camera" kind="outline" small onPress={() => setChoosing(true)} />}
                    {canPlace && !value.place && (
                        <Button title="Sítio" icon="pin" kind="outline" small onPress={() => onChange({ ...value, place: { name: '', categoryId: null } })} />
                    )}
                </View>
            )}
            <ErrorText>{error}</ErrorText>
        </View>
    );
}

/** Um sítio novo onde se está: nome e categoria. Fica à espera de aprovação. */
function PlaceFields({ value, onChange }: { value: Draft; onChange: (draft: Draft) => void }) {
    const { data, error } = useApi<{ data: PoiCategory[] }>('pois/categories');
    const place = value.place!;

    return (
        <View style={{ gap: 8, backgroundColor: colors.surface, borderRadius: 14, padding: 12 }}>
            <View style={{ flexDirection: 'row', alignItems: 'center' }}>
                <Text size={14} weight="bold" style={{ flex: 1 }}>Um sítio, aqui onde estás</Text>
                <IconButton icon="close" label="Tirar o sítio" onPress={() => onChange({ ...value, place: null })} />
            </View>
            <TextInput accessibilityLabel="Nome do sítio" placeholder="Nome do sítio" placeholderTextColor="#5F6B64" maxLength={200}
                value={place.name} onChangeText={(name) => onChange({ ...value, place: { ...place, name } })} style={styles.input} />
            <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 6 }}>
                {(data?.data ?? []).map((c) => (
                    <Chip key={c.id} label={c.name} selected={place.categoryId === c.id} onPress={() => onChange({ ...value, place: { ...place, categoryId: c.id } })} />
                ))}
            </View>
            <ErrorText>{data ? null : error}</ErrorText>
        </View>
    );
}

/** Um sítio só se publica com nome e categoria. */
export function isReady(draft: Draft): boolean {
    return draft.place === null || (draft.place.name.trim() !== '' && draft.place.categoryId !== null);
}

const styles = StyleSheet.create({
    input: {
        borderWidth: 1, borderColor: colors.border, borderRadius: 14, backgroundColor: colors.surface, minHeight: 48,
        paddingHorizontal: 14, paddingVertical: 12, fontFamily: fonts.regular, fontSize: 16, color: colors.ink, textAlignVertical: 'top',
    },
    photo: { width: '100%', aspectRatio: 16 / 9, borderRadius: 14, backgroundColor: colors.mapGround },
});
