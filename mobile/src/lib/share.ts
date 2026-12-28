import { Platform, Share } from 'react-native';

/** Abre o painel de partilha do telemóvel com um endereço. */
export async function shareLink(url: string, text?: string): Promise<void> {
    // O iPhone tem um campo próprio para o endereço; o Android só leva texto.
    await Share.share(Platform.OS === 'ios' ? { url, message: text ?? '' } : { message: text ? `${text} ${url}` : url }).catch(() => undefined);
}
