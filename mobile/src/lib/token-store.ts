import * as SecureStore from 'expo-secure-store';

const KEY = 'james.token';

/** O token fica no Keychain (iOS) ou no Keystore (Android). */
export const tokenStore = {
    // Lido também com o ecrã bloqueado, para enviar gravações depois de desbloquear uma vez.
    options: { keychainAccessible: SecureStore.AFTER_FIRST_UNLOCK_THIS_DEVICE_ONLY },
    get(): Promise<string | null> {
        return SecureStore.getItemAsync(KEY, this.options);
    },
    set(token: string): Promise<void> {
        return SecureStore.setItemAsync(KEY, token, this.options);
    },
    clear(): Promise<void> {
        return SecureStore.deleteItemAsync(KEY, this.options);
    },
};
