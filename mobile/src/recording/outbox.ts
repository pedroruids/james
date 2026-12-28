import { randomUUID } from 'expo-crypto';
import { useSyncExternalStore } from 'react';

import { api, ApiError, authHeaders, parseResponse } from '@/lib/api';
import { API_URL } from '@/lib/config';
import { isEmpty, splitText, type Draft } from '@/lib/draft';
import { storage } from '@/lib/storage';
import type { LngLat } from '@/lib/types';

import { forgetPhoto, keepPhoto, uploadFile } from './send-file';

/**
 * Publicações por enviar. Guardam-se primeiro no telemóvel e seguem quando há
 * rede; o `ref` evita que o servidor as receba duas vezes.
 */
type Base = { ref: string; userId: number; slug: string; route: string; error: string | null };
export type Outgoing = Base & (
    | {
        kind: 'entry'; type: 'note' | 'photo' | 'poi'; title: string; body: string | null; legId: number | null;
        at: LngLat | null; categoryId: number | null; photoUri: string | null;
    }
    | { kind: 'start'; startedAt: string }
);

const KEY = 'outbox';
let items: Outgoing[] | null = null;
const listeners = new Set<() => void>();

function all(): Outgoing[] {
    items ??= storage.get<Outgoing[]>(KEY) ?? [];

    return items;
}

function save(next: Outgoing[]): void {
    items = next;
    storage.set(KEY, next);
    listeners.forEach((listener) => listener());
}

export function useOutbox(): Outgoing[] {
    return useSyncExternalStore(
        (listener) => {
            listeners.add(listener);

            return () => listeners.delete(listener);
        },
        all,
        all,
    );
}

export type Destination = { userId: number; slug: string; route: string; legId: number | null; at: LngLat | null };

/** Põe uma publicação na fila. `fallback` é o título de uma foto sem texto. */
export function queueEntry(to: Destination, draft: Draft, fallback: string, forceTitle = false): void {
    if (isEmpty(draft) && !forceTitle) {
        return;
    }

    const ref = randomUUID();
    const { photoUri } = draft;
    // Sem local não se propõe um sítio: o nome dele fica como título da nota.
    const place = draft.place && draft.place.categoryId !== null && to.at ? draft.place : null;
    const heading = place?.name ?? draft.place?.name ?? null;
    const text = forceTitle || (heading !== null && !place) ? { title: heading ?? fallback, body: draft.text.trim() || null } : splitText(draft.text, fallback);
    const base = { ref, userId: to.userId, slug: to.slug, route: to.route, error: null, kind: 'entry' as const, legId: to.legId, at: to.at };
    const next: Outgoing[] = [];

    if (place) {
        next.push({ ...base, type: 'poi', title: place.name, body: draft.text.trim() || null, categoryId: place.categoryId, photoUri: null });
    }
    if (photoUri || !place) {
        // Um sítio não leva foto: a foto segue numa publicação própria.
        next.push({
            ...base, ref: place ? randomUUID() : ref, type: photoUri ? 'photo' : 'note', categoryId: null,
            title: place ? place.name : text.title, body: place ? null : text.body,
            photoUri: photoUri ? keepPhoto(photoUri, ref) : null,
        });
    }

    save([...all(), ...next]);
}

/** Diz no feed que se começou a rota, à hora a que foi, mesmo que só siga mais tarde. */
export function queueStart(to: Pick<Destination, 'userId' | 'slug' | 'route'>): void {
    save([...all(), { ref: randomUUID(), kind: 'start', startedAt: new Date().toISOString(), error: null, userId: to.userId, slug: to.slug, route: to.route }]);
}

export function discardOutgoing(ref: string): void {
    const item = all().find((i) => i.ref === ref);
    if (item?.kind === 'entry' && item.photoUri) {
        forgetPhoto(item.photoUri);
    }
    save(all().filter((i) => i.ref !== ref));
}

/** Envia o que está na fila. Devolve falso se parou por falta de rede. */
export async function sendOutbox(userId: number): Promise<boolean> {
    for (const item of all().filter((i) => i.userId === userId && i.error === null)) {
        try {
            await send(item);
            discardOutgoing(item.ref);
        } catch (error) {
            if (!(error instanceof ApiError) || ![403, 404, 413, 422].includes(error.status)) {
                return false;
            }
            save(all().map((i) => (i.ref === item.ref ? { ...i, error: error.message } : i)));
        }
    }

    return true;
}

export function retryOutgoing(ref: string): void {
    save(all().map((i) => (i.ref === ref ? { ...i, error: null } : i)));
}

async function send(item: Outgoing): Promise<void> {
    const route = `itineraries/${encodeURIComponent(item.slug)}`;

    if (item.kind === 'start') {
        await api(`${route}/start`, { method: 'POST', body: { started_at: item.startedAt } });

        return;
    }

    const fields = {
        type: item.type,
        title: item.title,
        client_ref: item.ref,
        ...(item.body ? { body: item.body } : {}),
        ...(item.legId ? { itinerary_track_id: String(item.legId) } : {}),
        ...(item.at ? { lon: String(item.at[0]), lat: String(item.at[1]) } : {}),
        ...(item.categoryId ? { poi_category_id: String(item.categoryId) } : {}),
    };

    if (item.photoUri) {
        const { status, body } = await uploadFile(`${API_URL}/api/${route}/entries`,
            { uri: item.photoUri, field: 'photo', mimeType: 'image/jpeg' }, fields, { Accept: 'application/json', ...authHeaders() });
        parseResponse(status, body);
    } else {
        await api(`${route}/entries`, { method: 'POST', body: fields });
    }
}
