import type { Entry } from './types';

const KINDS = {
    note: { label: 'Nota', color: '#2F5DA8', background: '#E6EDF8' },
    poi: { label: 'Sítio', color: '#A34516', background: '#F8E6DA' },
    photo: { label: 'Foto', color: '#7A4FA3', background: '#EFE7F6' },
    track: { label: 'Trilho', color: '#1E4634', background: '#E3F1E6' },
} as const;

export function entryKind(type: Entry['type']): (typeof KINDS)[Entry['type']] {
    return KINDS[type];
}
