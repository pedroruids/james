import { useFocusEffect } from 'expo-router';
import { useCallback, useRef } from 'react';

import type { RouteWeather } from './types';
import { useApi, type ApiState } from './use-api';

/** O tempo em cada dia da rota. Pede-se à parte e outra vez ao voltar ao ecrã; `null` enquanto não se sabe a rota. */
export function useRouteWeather(slug: string | null): ApiState<RouteWeather> {
    const state = useApi<RouteWeather>(slug && `itineraries/${encodeURIComponent(slug)}/weather`);
    const { reload } = state;
    const opened = useRef(false);

    useFocusEffect(useCallback(() => {
        if (opened.current) {
            void reload();
        }
        opened.current = true;
    }, [reload]));

    return state;
}
