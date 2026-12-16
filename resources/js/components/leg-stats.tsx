import { ElevationProfile } from '@/components/elevation-profile';
import { formatDistance, formatElevation } from '@/lib/format';
import { estimateTimes } from '@/lib/itinerary';
import type { ItineraryLeg } from '@/types';

/**
 * Barra com os números de um track da rota e o perfil de altimetria.
 */
export function LegStats({ leg }: { leg: ItineraryLeg }) {
    const times = estimateTimes(
        leg.track.distance_m,
        leg.track.elevation_gain_m,
    );
    const stats = [
        { label: 'Distância', value: formatDistance(leg.track.distance_m) },
        { label: 'Subida', value: formatElevation(leg.track.elevation_gain_m) },
        { label: 'A pé / bicicleta', value: `${times.walk} / ${times.bike}` },
    ];

    return (
        <div className="flex flex-wrap items-center gap-x-7 gap-y-3">
            {stats.map((stat) => (
                <div key={stat.label}>
                    <div className="text-xs text-muted-foreground">
                        {stat.label}
                    </div>
                    <div className="font-display text-xl font-bold">
                        {stat.value}
                    </div>
                </div>
            ))}
            {leg.track.geometry && (
                <div className="min-w-64 flex-1">
                    <ElevationProfile geometry={leg.track.geometry} />
                </div>
            )}
        </div>
    );
}
