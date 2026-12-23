const KEY = 'james.token';

/** Versão web (só para desenvolvimento). */
export const tokenStore = {
    async get(): Promise<string | null> {
        return globalThis.localStorage?.getItem(KEY) ?? null;
    },
    async set(token: string): Promise<void> {
        globalThis.localStorage?.setItem(KEY, token);
    },
    async clear(): Promise<void> {
        globalThis.localStorage?.removeItem(KEY);
    },
};
