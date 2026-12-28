import { useFocusEffect } from 'expo-router';
import { useCallback, useRef } from 'react';

import { useUnsent } from '@/recording/sync';

import { useSession } from './session';
import type { NextRoute } from './types';
import { useApi, type ApiState } from './use-api';

/** A rota que está a decorrer ou a próxima. Volta a perguntar ao regressar ao ecrã e depois de enviar uma gravação. */
export function useNextRoute(): ApiState<{ data: NextRoute | null }> {
    const { user } = useSession();
    // Quando uma gravação segue para o servidor, o dia avança.
    const unsent = useUnsent().length;
    const state = useApi<{ data: NextRoute | null }>(user ? 'home' : null);
    const { reload } = state;
    const seen = useRef<number | null>(null);

    useFocusEffect(useCallback(() => {
        if (seen.current !== null) {
            void reload();
        }
        seen.current = unsent;
    }, [reload, unsent]));

    return state;
}
