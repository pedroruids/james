import { useSyncExternalStore } from 'react';
import type { Track } from '@/types';

const STORAGE_KEY = 'james.track-selection';

/** Cores dos trilhos escolhidos, na lista e no mapa (repetem ao fim de seis). */
const COLORS = [
    '#1e4634',
    '#b4501c',
    '#2f6db5',
    '#f2b705',
    '#7a4e9e',
    '#1f8a8a',
];

type Selection = {
    /** Quem escolheu; null se ainda não tinha entrado. */
    userId: number | null;
    tracks: Track[];
};

const EMPTY: Selection = { userId: null, tracks: [] };
const NO_TRACKS: Track[] = [];

let current: Selection | null = null;
const listeners = new Set<() => void>();

/**
 * Trilhos escolhidos em "Explorar trilhos", pela ordem em que foram escolhidos.
 * Ficam na sessão do browser: mantêm-se ao mudar de página ou de filtro, ao
 * abrir um trilho e ao entrar na conta para criar a rota.
 */
export function useTrackSelection(userId: number | null) {
    const selection = useSyncExternalStore(subscribe, read, () => EMPTY);

    return {
        tracks: tracksFor(selection, userId),
        // Parte do que está guardado agora: o pedido de um trilho pode acabar depois de outra escolha.
        toggle: (track: Track) => {
            const tracks = tracksFor(read(), userId);
            write({
                userId,
                tracks: tracks.some((t) => t.id === track.id)
                    ? tracks.filter((t) => t.id !== track.id)
                    : [...tracks, track],
            });
        },
        clear: clearTrackSelection,
    };
}

/** Os trilhos privados de uma conta não passam para quem entrar a seguir. */
function tracksFor(selection: Selection, userId: number | null): Track[] {
    return selection.userId === null || selection.userId === userId
        ? selection.tracks
        : NO_TRACKS;
}

export function clearTrackSelection(): void {
    write(EMPTY);
}

export function selectionColor(index: number): string {
    return COLORS[index % COLORS.length];
}

/** Letra que se lê em cima da cor da escolha. */
export function selectionTextColor(index: number): string {
    return selectionColor(index) === '#f2b705' ? '#17211b' : '#ffffff';
}

function subscribe(listener: () => void): () => void {
    listeners.add(listener);

    return () => listeners.delete(listener);
}

function read(): Selection {
    if (current === null) {
        try {
            const stored = sessionStorage.getItem(STORAGE_KEY);
            current = stored ? (JSON.parse(stored) as Selection) : EMPTY;
        } catch {
            current = EMPTY;
        }
    }

    return current;
}

function write(selection: Selection): void {
    current = selection;

    try {
        sessionStorage.setItem(STORAGE_KEY, JSON.stringify(selection));
    } catch {
        // Sem espaço ou sem permissão: a escolha dura até recarregar a página.
    }

    listeners.forEach((listener) => listener());
}
