/** Versão web (só para desenvolvimento): localStorage. */
export const storage = {
    get<T>(key: string): T | null {
        const raw = globalThis.localStorage?.getItem(`james.${key}`) ?? null;

        return raw === null ? null : (JSON.parse(raw) as T);
    },
    set(key: string, value: unknown): void {
        try {
            globalThis.localStorage?.setItem(`james.${key}`, JSON.stringify(value));
        } catch {
            // Sem espaço: fica só em memória.
        }
    },
    remove(key: string): void {
        globalThis.localStorage?.removeItem(`james.${key}`);
    },
    removeWithPrefix(prefix: string): void {
        for (const key of Object.keys(globalThis.localStorage ?? {})) {
            if (key.startsWith(`james.${prefix}`)) {
                globalThis.localStorage.removeItem(key);
            }
        }
    },
};
