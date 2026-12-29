import type { Entry } from './types';

const KINDS = {
    note: { label: 'Nota', color: '#2F5DA8', background: '#E6EDF8' },
    poi: { label: 'Sítio', color: '#A34516', background: '#F8E6DA' },
    photo: { label: 'Foto', color: '#7A4FA3', background: '#EFE7F6' },
    track: { label: 'Trilho', color: '#1E4634', background: '#E3F1E6' },
    start: { label: 'Partida', color: '#6B4E00', background: '#FCEFC4' },
    end: { label: 'Fim', color: '#6B4E00', background: '#FCEFC4' },
} as const;

export function entryKind(entry: Pick<Entry, 'type' | 'started_at' | 'ended_at'>): (typeof KINDS)[keyof typeof KINDS] {
    return KINDS[entry.started_at ? 'start' : entry.ended_at ? 'end' : entry.type];
}
