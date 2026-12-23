import * as Location from 'expo-location';
import { useFocusEffect } from 'expo-router';
import { useCallback, useState } from 'react';

import type { LngLat } from './types';

export type PositionState = {
    position: LngLat | null;
    status: 'asking' | 'granted' | 'denied' | 'off';
};

/** Posição enquanto o ecrã está à vista (sem gravar). */
export function usePosition(): PositionState {
    const [state, setState] = useState<PositionState>({ position: null, status: 'asking' });

    useFocusEffect(
        useCallback(() => {
            let active = true;
            let subscription: Location.LocationSubscription | null = null;
            const move = ({ coords }: Location.LocationObject) => {
                if (active) {
                    setState({ position: [coords.longitude, coords.latitude], status: 'granted' });
                }
            };

            void (async () => {
                try {
                    const { granted } = await Location.requestForegroundPermissionsAsync();
                    if (!granted) {
                        setState((s) => ({ ...s, status: 'denied' }));

                        return;
                    }

                    // A última conhecida aparece logo; a exata demora uns segundos.
                    const last = await Location.getLastKnownPositionAsync({ maxAge: 10 * 60 * 1000 }).catch(() => null);
                    if (last) {
                        move(last);
                    }
                    const watching = await Location.watchPositionAsync(
                        { accuracy: Location.Accuracy.High, distanceInterval: 15 }, move,
                    );
                    if (active) {
                        subscription = watching;
                    } else {
                        watching.remove();
                    }
                } catch {
                    if (active) {
                        setState((s) => ({ ...s, status: 'off' }));
                    }
                }
            })();

            return () => {
                active = false;
                subscription?.remove();
            };
        }, []),
    );

    return state;
}
