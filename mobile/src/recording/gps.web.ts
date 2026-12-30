import * as Location from 'expo-location';

/** Versão web (só para desenvolvimento): GPS do browser, com a página aberta. */
let subscription: Location.LocationSubscription | null = null;

export async function startGps(): Promise<void> {
    const { receive } = await import('./recorder');
    subscription = await Location.watchPositionAsync(
        { accuracy: Location.Accuracy.BestForNavigation, distanceInterval: 5 },
        (location) => receive([location]),
    );
}

export async function stopGps(): Promise<void> {
    subscription?.remove();
    subscription = null;
}

export async function gpsRunning(): Promise<boolean> {
    return subscription !== null;
}

export async function askForNotice(): Promise<void> {}
