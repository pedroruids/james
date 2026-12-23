import { openDatabaseSync, type SQLiteDatabase } from 'expo-sqlite';

import type { Activity, ActivityStatus, RecordedPoint } from './types';

/**
 * Gravações no telemóvel (SQLite). Cada posição é escrita quando chega: se a app
 * for fechada a meio, não se perde o que já foi gravado.
 */
let database: SQLiteDatabase | null = null;

function db(): SQLiteDatabase {
    if (database === null) {
        database = openDatabaseSync('recordings.db');
        database.execSync(`
            PRAGMA journal_mode = WAL;
            CREATE TABLE IF NOT EXISTS activities (id TEXT PRIMARY KEY, status TEXT NOT NULL, data TEXT NOT NULL);
            CREATE TABLE IF NOT EXISTS points (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                activity_id TEXT NOT NULL,
                segment INTEGER NOT NULL,
                lat REAL NOT NULL,
                lon REAL NOT NULL,
                elevation REAL,
                time INTEGER NOT NULL
            );
            CREATE INDEX IF NOT EXISTS points_activity ON points (activity_id, id);
        `);
    }

    return database;
}

export const recordings = {
    save(activity: Activity, points: RecordedPoint[] = []): void {
        db().withTransactionSync(() => {
            db().runSync(
                'INSERT INTO activities (id, status, data) VALUES (?, ?, ?) ON CONFLICT (id) DO UPDATE SET status = excluded.status, data = excluded.data',
                activity.id, activity.status, JSON.stringify(activity),
            );
            for (const p of points) {
                db().runSync(
                    'INSERT INTO points (activity_id, segment, lat, lon, elevation, time) VALUES (?, ?, ?, ?, ?, ?)',
                    activity.id, p.segment, p.lat, p.lon, p.elevation, p.time,
                );
            }
        });
    },

    withStatus(...statuses: ActivityStatus[]): Activity[] {
        return db()
            .getAllSync<{ data: string }>(
                `SELECT data FROM activities WHERE status IN (${statuses.map(() => '?').join(',')}) ORDER BY rowid`,
                ...statuses,
            )
            .map((row) => JSON.parse(row.data) as Activity);
    },

    find(id: string): Activity | null {
        const row = db().getFirstSync<{ data: string }>('SELECT data FROM activities WHERE id = ?', id);

        return row ? (JSON.parse(row.data) as Activity) : null;
    },

    points(id: string): RecordedPoint[] {
        return db().getAllSync<RecordedPoint>(
            'SELECT segment, lat, lon, elevation, time FROM points WHERE activity_id = ? ORDER BY id', id,
        );
    },

    remove(id: string): void {
        db().withTransactionSync(() => {
            db().runSync('DELETE FROM points WHERE activity_id = ?', id);
            db().runSync('DELETE FROM activities WHERE id = ?', id);
        });
    },
};
