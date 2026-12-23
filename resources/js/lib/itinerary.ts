import { formatDuration } from '@/lib/format';
import type { EntryType, PoiGroup } from '@/types';

/** Cores do design: etapas a verde, variantes a laranja, selecionado a amarelo. */
export const legColors = {
    stage: '#1e4634',
    optional: '#b4501c',
    selected: '#f2b705',
} as const;

export const entryStyles: Record<
    EntryType,
    { label: string; fg: string; bg: string }
> = {
    note: { label: 'Nota', fg: '#2f5da8', bg: '#e6edf8' },
    poi: { label: 'POI', fg: '#b4501c', bg: '#f8e6da' },
    photo: { label: 'Foto', fg: '#7a4fa3', bg: '#efe7f6' },
    track: { label: 'Trilho', fg: '#1e4634', bg: '#e3ece6' },
};

export const poiGroups: { key: PoiGroup; label: string; color: string }[] = [
    { key: 'dormir', label: 'Dormir', color: '#2f5da8' },
    { key: 'comer', label: 'Comer e beber', color: '#b4501c' },
    { key: 'ver', label: 'Ver', color: '#1e6b3a' },
    { key: 'servicos', label: 'Serviços', color: '#4e5a53' },
];

/**
 * Estimativa simples de tempo (minutos), como no design:
 * a pé 4,5 km/h + 10 min por cada 100 m de subida; de bicicleta 14 km/h + 1 min por 12 m.
 */
export function estimateTimes(
    distanceM: number,
    gainM: number | null,
): { walk: string; bike: string } {
    const km = distanceM / 1000;
    const up = gainM ?? 0;

    return {
        walk: formatDuration(Math.round((km / 4.5) * 60 + up / 10) * 60),
        bike: formatDuration(Math.round((km / 14) * 60 + up / 12) * 60),
    };
}

export function formatDate(iso: string | null): string {
    return iso
        ? new Date(iso).toLocaleDateString('pt-PT', {
              day: 'numeric',
              month: 'short',
          })
        : '';
}

/** Dia de uma etapa: a data de início mais os dias que passaram ("3 de maio"). */
export function stageDate(startsOn: string, day: number): string {
    const [year, month, date] = startsOn.split('-').map(Number);

    return new Date(year, month - 1, date + day - 1).toLocaleDateString(
        'pt-PT',
        { day: 'numeric', month: 'long' },
    );
}
