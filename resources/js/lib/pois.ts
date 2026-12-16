import { poiGroups } from '@/lib/itinerary';
import type { PoiGroup, PoiStatus } from '@/types';

export function groupOf(key: PoiGroup) {
    return poiGroups.find((g) => g.key === key) ?? poiGroups[0];
}

export const statusLabels: Record<
    PoiStatus,
    { label: string; className: string }
> = {
    pending: {
        label: 'À espera de aprovação',
        className: 'bg-caminho/20 text-amber-900',
    },
    approved: { label: 'Aprovado', className: 'bg-forest/10 text-forest' },
    rejected: { label: 'Rejeitado', className: 'bg-red-100 text-red-800' },
};
