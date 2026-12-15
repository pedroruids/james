import { formatDistance, formatDuration, formatElevation } from '@/lib/format';
import type { Track } from '@/types';

export function TrackStats({ track }: { track: Track }) {
    const stats = [
        { label: 'Distância', value: formatDistance(track.distance_m) },
        { label: 'Subida', value: formatElevation(track.elevation_gain_m) },
        { label: 'Descida', value: formatElevation(track.elevation_loss_m) },
        { label: 'Alt. máxima', value: formatElevation(track.max_elevation_m) },
        { label: 'Duração', value: formatDuration(track.duration_s) },
    ];

    return (
        <dl className="grid grid-cols-2 gap-3 sm:grid-cols-5">
            {stats.map((stat) => (
                <div key={stat.label} className="rounded-lg border p-3">
                    <dt className="text-xs text-muted-foreground">
                        {stat.label}
                    </dt>
                    <dd className="text-lg font-semibold">{stat.value}</dd>
                </div>
            ))}
        </dl>
    );
}
