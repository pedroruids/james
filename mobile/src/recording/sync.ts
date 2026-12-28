import { useSyncExternalStore } from 'react';

import { ApiError, authHeaders, parseResponse } from '@/lib/api';
import { API_URL } from '@/lib/config';
import { buildGpx } from '@/lib/gpx';

import { recordings } from './db';
import { sendOutbox } from './outbox';
import { sendFile } from './send-file';
import { GUEST, type Activity } from './types';

/**
 * Envio das gravações guardadas. Sem rede ficam no telemóvel e tenta-se outra vez
 * quando a app volta a abrir; o `client_ref` evita duplicados no servidor.
 */
let pending: Activity[] | null = null;
let running: Promise<void> | null = null;
let queued = false;
const listeners = new Set<() => void>();

function refresh(): void {
    pending = recordings.withStatus('pending', 'finished');
    listeners.forEach((listener) => listener());
}

function snapshot(): Activity[] {
    pending ??= recordings.withStatus('pending', 'finished');

    return pending;
}

/** Gravações que ainda só existem no telemóvel. */
export function useUnsent(): Activity[] {
    return useSyncExternalStore(
        (listener) => {
            listeners.add(listener);

            return () => listeners.delete(listener);
        },
        snapshot,
        snapshot,
    );
}

export function saveForSending(activity: Activity): void {
    recordings.save({ ...activity, status: 'pending', error: null });
    refresh();
}

export function discard(id: string): void {
    recordings.remove(id);
    refresh();
}

/** Chamado ao terminar uma gravação, para aparecer logo nas listas. */
export function unsentChanged(): void {
    refresh();
}

export function syncPending(userId: number): Promise<void> {
    if (running) {
        // Pode ter entrado mais uma gravação depois de começar.
        queued = true;

        return running;
    }

    running = (async () => {
        do {
            queued = false;
            await sendAll(userId);
        } while (queued);
    })().finally(() => {
        running = null;
    });

    return running;
}

/** Gravações desta pessoa, e as feitas sem conta neste telemóvel. */
export function isMine(activity: Activity, userId: number | undefined): boolean {
    return activity.userId === GUEST || activity.userId === userId;
}

async function sendAll(userId: number): Promise<void> {
    // Só as de quem está com a sessão aberta: outra conta não fica com elas.
    for (const activity of recordings.withStatus('pending').filter((a) => a.userId === userId)) {
        try {
            const { status, body } = await sendFile(
                `${API_URL}/api/tracks`,
                buildGpx(activity.name, recordings.points(activity.id)),
                {
                    name: activity.name,
                    activity_type: activity.activityType,
                    visibility: activity.visibility,
                    client_ref: activity.id,
                    ...(activity.day ? { itinerary: activity.day.slug, leg_id: String(activity.day.legId) } : {}),
                },
                { Accept: 'application/json', ...authHeaders() },
            );
            parseResponse(status, body);
            recordings.remove(activity.id);
        } catch (error) {
            const refused = error instanceof ApiError && [413, 422].includes(error.status);
            if (refused) {
                recordings.save({ ...activity, error: (error as ApiError).message });
            } else {
                // Sem rede, sessão terminada ou servidor em baixo: fica para a próxima.
                break;
            }
        }
    }
    refresh();
    await sendOutbox(userId);
}
