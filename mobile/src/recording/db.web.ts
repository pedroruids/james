import { storage } from '@/lib/storage';

import type { Activity, ActivityStatus, RecordedPoint } from './types';

/** Versão web (só para desenvolvimento), em localStorage. */
type Row = { activity: Activity; points: RecordedPoint[] };

const all = () => storage.get<Record<string, Row>>('recordings') ?? {};

export const recordings = {
    save(activity: Activity, points: RecordedPoint[] = []): void {
        const rows = all();
        rows[activity.id] = { activity, points: [...(rows[activity.id]?.points ?? []), ...points] };
        storage.set('recordings', rows);
    },
    withStatus(...statuses: ActivityStatus[]): Activity[] {
        return Object.values(all()).map((r) => r.activity).filter((a) => statuses.includes(a.status));
    },
    find(id: string): Activity | null {
        return all()[id]?.activity ?? null;
    },
    points(id: string): RecordedPoint[] {
        return all()[id]?.points ?? [];
    },
    remove(id: string): void {
        const rows = all();
        delete rows[id];
        storage.set('recordings', rows);
    },
};
