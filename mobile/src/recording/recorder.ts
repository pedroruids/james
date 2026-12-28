import { randomUUID } from 'expo-crypto';
import * as Haptics from 'expo-haptics';
import type { LocationObject } from 'expo-location';
import * as Speech from 'expo-speech';
import { useSyncExternalStore } from 'react';

import { alertsFor, buildRoute, guide, type Alert, type FollowRoute, type Guidance, type Mode } from '@/lib/copilot';
import { getFollow, setFollow, type Follow } from '@/lib/follow';
import { distance } from '@/lib/geo';
import { getSettings } from '@/lib/settings';
import type { LngLat } from '@/lib/types';

import { accumulate, pauseAt } from './accumulate';
import { recordings } from './db';
import { gpsRunning, startGps, stopGps } from './gps';
import { hideNotice, showNotice } from './notice';
import type { Activity, RouteDay } from './types';

/**
 * A gravação em curso. O GPS chama `receive()` (também com o ecrã desligado); os
 * ecrãs leem com `useRecorder()`.
 */
export type RecorderState = {
    activity: Activity | null;
    position: LngLat | null;
    guidance: Guidance | null;
    alert: Alert | null;
    /** Por onde se andou, com menos pontos, para desenhar no mapa. */
    trail: LngLat[];
};

let state: RecorderState = { activity: null, position: null, guidance: null, alert: null, trail: [] };
let loaded = false;
let route: FollowRoute | null = null;
let given = new Set<string>();
const listeners = new Set<() => void>();

function update(change: Partial<RecorderState>): void {
    state = { ...state, ...change };
    listeners.forEach((listener) => listener());
}

/** Recupera a gravação que estava a decorrer, se a app foi fechada. */
function load(): void {
    if (loaded) {
        return;
    }
    loaded = true;
    const activity = recordings.withStatus('recording', 'paused')[0] ?? null;
    if (activity) {
        prepareRoute(activity);
        state = { ...state, activity, trail: thin([], recordings.points(activity.id).map((p) => [p.lon, p.lat])) };
    }
}

function prepareRoute(activity: Activity): void {
    const follow = activity.following ? getFollow() : null;
    route = follow ? buildRoute(follow.line, follow.pois) : null;
    given = new Set();
}

export function useRecorder(): RecorderState {
    return useSyncExternalStore(
        (listener) => {
            listeners.add(listener);

            return () => listeners.delete(listener);
        },
        getRecorder,
        getRecorder,
    );
}

export function getRecorder(): RecorderState {
    load();

    return state;
}

/** O trilho que se está a seguir, já com subidas e viragens calculadas. */
export function followedRoute(): FollowRoute | null {
    load();

    return route;
}

/** Ao abrir a app: se o sistema parou o GPS, a gravação fica em pausa. */
export async function recover(): Promise<void> {
    load();
    const { activity } = state;
    if (activity?.status === 'recording' && !(await gpsRunning())) {
        const paused = pauseAt(activity, activity.last?.time ?? activity.resumedAt ?? Date.now());
        recordings.save(paused);
        update({ activity: paused });
    }
}

export async function start(options: {
    userId: number;
    name: string;
    activityType: string;
    mode: Mode;
    follow: Follow | null;
    /** O dia da rota onde fica guardado. */
    day: RouteDay | null;
}): Promise<void> {
    load();
    if (state.activity) {
        return;
    }

    const now = Date.now();
    const activity: Activity = {
        id: randomUUID(),
        userId: options.userId,
        status: 'recording',
        name: options.name,
        activityType: options.activityType,
        // Quem grava decide no fim se mostra a outros.
        visibility: 'private',
        mode: options.mode,
        startedAt: now,
        activeMs: 0,
        resumedAt: now,
        segment: 0,
        points: 0,
        distance: 0,
        gain: 0,
        elevationRef: null,
        last: null,
        following: options.follow !== null,
        along: null,
        day: options.day,
        error: null,
    };

    if (options.follow) {
        setFollow(options.follow);
    }
    prepareRoute(activity);
    recordings.save(activity);
    update({ activity, position: null, guidance: null, alert: null, trail: [] });

    try {
        await startGps();
        notify();
    } catch (error) {
        recordings.remove(activity.id);
        update({ activity: null });
        throw error;
    }
}

export async function pause(): Promise<void> {
    load();
    if (state.activity?.status !== 'recording') {
        return;
    }

    const activity = pauseAt(state.activity, Date.now());
    recordings.save(activity);
    update({ activity });
    await stopGps();
    hideNotice();
}

export async function resume(): Promise<void> {
    load();
    if (state.activity?.status !== 'paused') {
        return;
    }

    const paused = state.activity;
    const activity: Activity = { ...paused, status: 'recording', resumedAt: Date.now() };
    recordings.save(activity);
    update({ activity });

    try {
        await startGps();
        notify();
    } catch (error) {
        recordings.save(paused);
        update({ activity: paused });
        throw error;
    }
}

/** Para de gravar. A gravação espera no ecrã final por "Guardar". */
export async function finish(): Promise<string | null> {
    load();
    const { activity } = state;
    if (!activity) {
        return null;
    }

    const stopped = activity.status === 'recording' ? pauseAt(activity, Date.now()) : activity;
    recordings.save({ ...stopped, status: 'finished' });
    update({ activity: null, guidance: null, alert: null, trail: [] });
    await stopGps();
    hideNotice();
    void Speech.stop();

    return activity.id;
}

/** "Continuar a gravar" a partir do ecrã final: volta em pausa e retoma. */
export async function reopen(id: string): Promise<void> {
    load();
    const activity = recordings.find(id);
    if (!activity || state.activity) {
        return;
    }

    const paused: Activity = { ...activity, status: 'paused' };
    recordings.save(paused);
    prepareRoute(paused);
    update({ activity: paused, trail: thin([], recordings.points(id).map((p) => [p.lon, p.lat])) });
    await resume();
}

export function dismissAlert(): void {
    update({ alert: null });
}

/** Posições novas do GPS. */
export function receive(locations: LocationObject[]): void {
    load();
    const { activity } = state;
    if (activity?.status !== 'recording' || locations.length === 0) {
        return;
    }

    const result = accumulate(
        activity,
        locations.map(({ coords, timestamp }) => ({
            lat: coords.latitude,
            lon: coords.longitude,
            elevation: coords.altitude,
            accuracy: coords.accuracy,
            time: Math.round(timestamp),
        })),
        getSettings().autoPause,
    );
    if (result.points.length === 0) {
        return;
    }

    let next = result.activity;
    const last = result.points[result.points.length - 1];
    const position: LngLat = [last.lon, last.lat];
    let guidance: Guidance | null = null;
    let alert = state.alert;

    if (route) {
        guidance = guide(route, position, next.along, next.mode);
        if (guidance && !guidance.offRoute) {
            next = { ...next, along: guidance.along };
        }
        if (guidance) {
            const alerts = alertsFor(route, guidance, given, next.mode, { climbs: getSettings().climbs });
            announce(alerts);
            alert = alerts[alerts.length - 1] ?? alert;
        }
    }

    recordings.save(next, result.points);
    update({ activity: next, position, guidance, alert, trail: thin(state.trail, result.points.map((p) => [p.lon, p.lat])) });
    showNotice(next);
}

/** Põe o aviso logo ao começar: o serviço de localização demora um instante a arrancar. */
function notify(tries = 10): void {
    const { activity } = state;
    if (activity?.status === 'recording' && !showNotice(activity) && tries > 0) {
        setTimeout(() => notify(tries - 1), 500);
    }
}

/** Junta pontos ao desenho, um a cada 20 m. */
function thin(trail: LngLat[], points: LngLat[]): LngLat[] {
    const next = [...trail];
    for (const point of points) {
        if (next.length === 0 || distance(next[next.length - 1], point) >= 20) {
            next.push(point);
        }
    }

    return next.length === trail.length ? trail : next;
}

function announce(alerts: Alert[]): void {
    if (alerts.length === 0) {
        return;
    }

    void Haptics.notificationAsync(
        alerts.some((a) => a.kind === 'off')
            ? Haptics.NotificationFeedbackType.Warning
            : Haptics.NotificationFeedbackType.Success,
    ).catch(() => undefined);

    if (getSettings().voice) {
        alerts.forEach((a) => Speech.speak(a.speech, { language: 'pt-PT' }));
    }
}
