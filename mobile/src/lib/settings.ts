import { useSyncExternalStore } from 'react';

import { storage } from './storage';

/** Preferências do co-piloto neste telemóvel. */
export type Settings = {
    /** Avisos por voz. */
    voice: boolean;
    /** Avisar das subidas e da última água. */
    climbs: boolean;
    /** Manter o ecrã ligado durante a gravação. */
    keepAwake: boolean;
    /** Parado mais de um minuto não conta como tempo a andar. */
    autoPause: boolean;
    /** Avisar no feed ao começar um dia. */
    announce: boolean;
};

const DEFAULTS: Settings = { voice: true, climbs: true, keepAwake: false, autoPause: true, announce: true };
let current: Settings | null = null;
const listeners = new Set<() => void>();

export function getSettings(): Settings {
    current ??= { ...DEFAULTS, ...storage.get<Partial<Settings>>('settings') };

    return current;
}

export function updateSettings(change: Partial<Settings>): void {
    current = { ...getSettings(), ...change };
    storage.set('settings', current);
    listeners.forEach((listener) => listener());
}

export function useSettings(): Settings {
    return useSyncExternalStore(
        (listener) => {
            listeners.add(listener);

            return () => listeners.delete(listener);
        },
        getSettings,
        getSettings,
    );
}
