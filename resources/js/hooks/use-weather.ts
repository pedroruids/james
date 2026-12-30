import { useEffect, useState } from 'react';
import type { DayWeather, StageWeather } from '@/types';

export type Loaded<T> = {
    data: T | null;
    state: 'loading' | 'ready' | 'failed';
};

/** O tempo pede-se à parte: a página abre logo, mesmo que a previsão demore. */
function useJson<T>(url: string | null): Loaded<T> {
    const [result, setResult] = useState<{ url: string; data: T | null }>();

    useEffect(() => {
        if (url === null) {
            return;
        }

        const controller = new AbortController();
        fetch(url, {
            headers: { Accept: 'application/json' },
            signal: controller.signal,
        })
            .then(async (response) => {
                if (!response.ok) {
                    throw new Error(String(response.status));
                }

                setResult({ url, data: (await response.json()) as T });
            })
            .catch(() => {
                if (!controller.signal.aborted) {
                    setResult({ url, data: null });
                }
            });

        return () => controller.abort();
    }, [url]);

    if (result === undefined || result.url !== url) {
        return { data: null, state: 'loading' };
    }

    return { data: result.data, state: result.data ? 'ready' : 'failed' };
}

/** O tempo em cada dia da rota; `null` sem data de partida. */
export function useRouteWeather(url: string | null): StageWeather[] | null {
    return useJson<{ days: StageWeather[] }>(url).data?.days ?? null;
}

export function useDayWeather(url: string): Loaded<DayWeather> {
    return useJson<DayWeather>(url);
}
