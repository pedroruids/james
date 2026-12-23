import { useCallback, useEffect, useRef, useState } from 'react';

import { api, ApiError, errorMessage } from './api';
import { storage } from './storage';
import type { Page, TrackPage } from './types';

const PREFIX = 'cache:';

export function clearApiCache(): void {
    storage.removeWithPrefix(PREFIX);
}

export type ApiState<T> = {
    data: T | null;
    error: string | null;
    /** O que se vê é uma cópia guardada, porque não há rede. */
    stale: boolean;
    loading: boolean;
    reload: () => Promise<void>;
    setData: (update: (current: T) => T) => void;
};

/**
 * Lê da API. Mostra logo a última resposta guardada no telemóvel e atualiza-a;
 * sem rede, fica a guardada.
 */
export function useApi<T>(path: string | null): ApiState<T> {
    const [state, setState] = useState(() => initial<T>(path));
    // Muda com o caminho: uma resposta atrasada não pode cair no ecrã de outro.
    const current = useRef(path);

    if (state.path !== path) {
        setState(initial<T>(path));
    }

    const reload = useCallback(async () => {
        if (path === null) {
            return;
        }

        current.current = path;
        setState((s) => (s.path === path ? { ...s, loading: true } : s));

        try {
            const data = await api<T>(path);
            storage.set(PREFIX + path, data);
            if (current.current === path) {
                setState({ path, data, error: null, stale: false, loading: false });
            }
        } catch (error) {
            const offline = error instanceof ApiError && error.offline;
            if (!offline) {
                storage.remove(PREFIX + path);
            }
            if (current.current === path) {
                setState((s) => ({
                    path,
                    data: offline ? s.data : null,
                    error: offline && s.data ? null : errorMessage(error),
                    stale: offline && s.data !== null,
                    loading: false,
                }));
            }
        }
    }, [path]);

    useEffect(() => {
        void reload();
    }, [reload]);

    const setData = useCallback((update: (value: T) => T) => {
        setState((s) => (s.data === null ? s : { ...s, data: update(s.data) }));
    }, []);

    return { data: state.data, error: state.error, stale: state.stale, loading: state.loading, reload, setData };
}

function initial<T>(path: string | null) {
    return {
        path,
        data: path === null ? null : storage.get<T>(PREFIX + path),
        error: null as string | null,
        stale: false,
        loading: path !== null,
    };
}

export type PagedState<T> = ApiState<T[]> & { loadMore: () => void; loadingMore: boolean; hasMore: boolean };

/** A página seguinte, nos dois formatos da API. */
function nextOf<T>(page: Page<T> | TrackPage): number | null {
    if ('meta' in page) {
        return page.meta.current_page < page.meta.last_page ? page.meta.current_page + 1 : null;
    }

    return page.next_page;
}

/** Lista com páginas (`next_page` ou `meta`). A primeira fica guardada no telemóvel. */
export function usePages<T extends { id: number | string }>(path: string): PagedState<T> {
    const first = useApi<Page<T>>(path);
    const [more, setMore] = useState<{ base: Page<T> | null; items: T[]; next: number | null; loading: boolean }>({
        base: null, items: [], next: null, loading: false,
    });

    // Uma primeira página nova deita fora as seguintes.
    const valid = more.base !== null && more.base === first.data;
    const next = valid ? more.next : (first.data ? nextOf(first.data) : null);
    const loadingMore = valid && more.loading;

    const loadMore = async () => {
        const base = first.data;
        if (base === null || next === null || loadingMore) {
            return;
        }

        const items = valid ? more.items : [];
        setMore({ base, items, next, loading: true });
        try {
            const page = await api<Page<T>>(`${path}${path.includes('?') ? '&' : '?'}page=${next}`);
            setMore((m) => (m.base === base ? { base, items: [...items, ...page.data], next: nextOf(page), loading: false } : m));
        } catch {
            setMore((m) => (m.base === base ? { ...m, loading: false } : m));
        }
    };

    const seen = new Set<number | string>();
    const all = first.data
        ? [...first.data.data, ...(valid ? more.items : [])].filter((item) => !seen.has(item.id) && seen.add(item.id))
        : null;

    return {
        ...first,
        data: all,
        setData: (update) => {
            if (first.data === null) {
                return;
            }
            const base = { ...first.data, data: update(first.data.data) };
            first.setData(() => base);
            if (valid) {
                setMore({ ...more, base, items: update(more.items) });
            }
        },
        loadMore: () => void loadMore(),
        loadingMore,
        hasMore: next !== null,
    };
}
