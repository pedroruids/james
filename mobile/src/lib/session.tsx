import * as Device from 'expo-device';
import { createContext, use, useCallback, useEffect, useMemo, useState, type ReactNode } from 'react';

import { api, setToken, setUnauthorizedHandler } from './api';
import { setFollow } from './follow';
import { storage } from './storage';
import { tokenStore } from './token-store';
import type { Me } from './types';
import { clearApiCache } from './use-api';

type Session = {
    /** `undefined` enquanto se lê o que está guardado. */
    user: Me | null | undefined;
    signIn: (email: string, password: string, code?: string) => Promise<void>;
    signOut: () => Promise<void>;
    refresh: () => Promise<void>;
};

const SessionContext = createContext<Session | null>(null);

export function SessionProvider({ children }: { children: ReactNode }) {
    const [user, setUser] = useState<Me | null | undefined>(undefined);

    const forget = useCallback(async () => {
        setToken(null);
        storage.remove('me');
        clearApiCache();
        setFollow(null);
        setUser(null);
        await tokenStore.clear();
    }, []);

    const remember = useCallback((me: Me) => {
        storage.set('me', me);
        setUser(me);
    }, []);

    const refresh = useCallback(async () => {
        try {
            remember((await api<{ data: Me }>('me')).data);
        } catch {
            // Sem rede continua com o que tem; com 401 já se terminou a sessão.
        }
    }, [remember]);

    useEffect(() => {
        setUnauthorizedHandler(() => void forget());

        void (async () => {
            const token = await tokenStore.get().catch(() => null);
            const me = storage.get<Me>('me');
            if (!token || !me) {
                setUser(null);

                return;
            }
            setToken(token);
            setUser(me);
            await refresh();
        })();

        return () => setUnauthorizedHandler(null);
    }, [forget, refresh]);

    const value = useMemo<Session>(() => ({
        user,
        refresh,
        async signIn(email, password, code) {
            const result = await api<{ token: string; user: Me }>('auth/token', {
                method: 'POST',
                body: { email: email.trim(), password, code, device_name: Device.deviceName ?? Device.modelName ?? 'Telemóvel' },
            });
            await tokenStore.set(result.token);
            setToken(result.token);
            remember(result.user);
        },
        async signOut() {
            // Mesmo sem rede, sai neste telemóvel.
            await api('auth/token', { method: 'DELETE' }).catch(() => undefined);
            await forget();
        },
    }), [user, refresh, remember, forget]);

    return <SessionContext value={value}>{children}</SessionContext>;
}

export function useSession(): Session {
    const session = use(SessionContext);
    if (session === null) {
        throw new Error('useSession fora do SessionProvider');
    }

    return session;
}

/** Quem tem a sessão aberta, nos ecrãs que só existem com sessão. */
export function useMe(): Me {
    const { user } = useSession();
    if (!user) {
        throw new Error('Este ecrã precisa de sessão');
    }

    return user;
}
