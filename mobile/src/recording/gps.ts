import * as Location from 'expo-location';
import { PermissionsAndroid, Platform } from 'react-native';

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

/** No Android, o aviso "a gravar" só aparece na barra com esta autorização. Sem ela grava na mesma. */
export async function askForNotice(): Promise<void> {
    if (Platform.OS === 'android' && Platform.Version >= 33) {
        await PermissionsAndroid.request(PermissionsAndroid.PERMISSIONS.POST_NOTIFICATIONS).catch(() => undefined);
    }
}

export async function stopGps(): Promise<void> {
    if (await gpsRunning()) {
        await Location.stopLocationUpdatesAsync(LOCATION_TASK);
    }
}

export function gpsRunning(): Promise<boolean> {
    return Location.hasStartedLocationUpdatesAsync(LOCATION_TASK);
}
