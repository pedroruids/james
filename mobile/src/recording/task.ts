import type { LocationObject } from 'expo-location';
import * as TaskManager from 'expo-task-manager';

import { LOCATION_TASK } from './gps';
import { receive } from './recorder';

TaskManager.defineTask<{ locations?: LocationObject[] }>(LOCATION_TASK, async ({ data, error }) => {
    if (error) {
        console.warn('GPS:', error.message);

        return;
    }

    receive(data?.locations ?? []);
});
