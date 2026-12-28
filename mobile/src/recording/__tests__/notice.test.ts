jest.mock('expo', () => {
    const native = { show: jest.fn(() => true), hide: jest.fn() };

    return { requireOptionalNativeModule: () => native };
});
jest.mock('@/lib/settings', () => ({ getSettings: () => ({ autoPause: false }) }));

import { requireOptionalNativeModule } from 'expo';

import { hideNotice, showNotice } from '../notice';
import type { Activity } from '../types';

const mockNative = requireOptionalNativeModule('RecordingNotice') as unknown as { show: jest.Mock; hide: jest.Mock };
const NOW = 1_800_000_000_000;
const activity = {
    id: 'a', status: 'recording', name: 'Volta secreta', activeMs: 60_000, resumedAt: NOW - 30_000, distance: 3240, gain: 118,
} as Activity;

beforeEach(() => {
    jest.spyOn(Date, 'now').mockReturnValue(NOW);
    hideNotice();
    jest.clearAllMocks();
});

test('mostra distância, subida e o tempo sem as pausas', () => {
    showNotice(activity);

    expect(mockNative.show).toHaveBeenCalledWith('O james está a gravar', '3,2 km · ↑ 118 m', NOW - 90_000);
});

test('só incomoda o Android quando o texto muda', () => {
    showNotice(activity);
    showNotice({ ...activity, distance: 3242 });
    showNotice({ ...activity, distance: 3310 });

    expect(mockNative.show).toHaveBeenCalledTimes(2);
});

test('volta a tentar enquanto o serviço não arranca', () => {
    mockNative.show.mockReturnValueOnce(false);

    expect(showNotice(activity)).toBe(false);
    expect(showNotice(activity)).toBe(true);
});
