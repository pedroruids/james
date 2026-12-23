import * as Location from 'expo-location';

export const LOCATION_TASK = 'james-recording';

/** Liga o GPS em segundo plano. No Android mostra a notificação "a gravar". */
export async function startGps(): Promise<void> {
    await Location.startLocationUpdatesAsync(LOCATION_TASK, {
        accuracy: Location.Accuracy.BestForNavigation,
        timeInterval: 2000,
        distanceInterval: 5,
        activityType: Location.ActivityType.Fitness,
        pausesUpdatesAutomatically: false,
        showsBackgroundLocationIndicator: true,
        foregroundService: {
            notificationTitle: 'O james está a gravar',
            notificationBody: 'O teu percurso continua a ser gravado com o ecrã desligado.',
            notificationColor: '#1E4634',
        },
    });
}

export async function stopGps(): Promise<void> {
    if (await gpsRunning()) {
        await Location.stopLocationUpdatesAsync(LOCATION_TASK);
    }
}

export function gpsRunning(): Promise<boolean> {
    return Location.hasStartedLocationUpdatesAsync(LOCATION_TASK);
}
