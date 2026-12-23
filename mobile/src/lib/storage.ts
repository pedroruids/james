import Storage from 'expo-sqlite/kv-store';

/** Pequenos valores guardados no telemóvel, para abrir logo e sem rede. */
export const storage = {
    get<T>(key: string): T | null {
        const raw = Storage.getItemSync(key);

        return raw === null ? null : (JSON.parse(raw) as T);
    },
    set(key: string, value: unknown): void {
        Storage.setItemSync(key, JSON.stringify(value));
    },
    remove(key: string): void {
        Storage.removeItemSync(key);
    },
    removeWithPrefix(prefix: string): void {
        for (const key of Storage.getAllKeysSync()) {
            if (key.startsWith(prefix)) {
                Storage.removeItemSync(key);
            }
        }
    },
};
