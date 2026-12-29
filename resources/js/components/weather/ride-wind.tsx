import { formatDistance } from '@/lib/format';
import { windSides } from '@/lib/weather';
import { cn } from '@/lib/utils';
import type { RideWind as RideWindData, WindSide } from '@/types';

const order: WindSide[] = ['head', 'tail', 'side', 'calm'];

/** O vento ao longo do trilho, para quem vai de bicicleta. */
export function RideWind({ wind, hour }: { wind: RideWindData; hour: number }) {
    const total = wind.pieces[wind.pieces.length - 1]?.to_m ?? 0;
    const meters: Record<WindSide, number> = {
        head: wind.head_m,
        tail: wind.tail_m,
        side: wind.side_m,
        calm: wind.calm_m,
    };

    if (total === 0) {
        return null;
    }

    return (
        <div className="flex flex-col gap-2">
            <h4 className="text-sm font-semibold">Vento na bicicleta</h4>
            {(wind.better_hour !== null || wind.better_reversed) && (
                <p className="text-sm">
                    {wind.better_hour !== null &&
                        `Se saíres às ${wind.better_hour}h em vez das ${hour}h, apanhas menos vento contra. `}
                    {wind.better_reversed &&
                        'Ao contrário, este trilho tem menos vento contra.'}
                </p>
            )}
            <div
                className="flex h-4 w-full gap-0.5"
                role="img"
                aria-label={order
                    .filter((side) => meters[side] > 0)
                    .map(
                        (side) =>
                            `${windSides[side].label}: ${formatDistance(meters[side])}`,
                    )
                    .join(', ')}
            >
                {wind.pieces.map((piece) => (
                    <span
                        key={piece.from_m}
                        title={`${windSides[piece.side].label}, até ${piece.speed} km/h · km ${km(piece.from_m)} a ${km(piece.to_m)}`}
                        className={cn(
                            'h-full rounded-xs',
                            windSides[piece.side].className,
                        )}
                        style={{ flexGrow: piece.to_m - piece.from_m }}
                    />
                ))}
            </div>
            <div className="flex justify-between text-xs text-muted-foreground">
                <span>Partida</span>
                <span>{formatDistance(total)}</span>
            </div>
            <ul className="flex flex-wrap gap-x-4 gap-y-1 text-sm">
                {order
                    .filter((side) => meters[side] > 0)
                    .map((side) => (
                        <li key={side} className="flex items-center gap-1.5">
                            <span
                                className={cn(
                                    'size-3 rounded-xs',
                                    windSides[side].className,
                                )}
                            />
                            {windSides[side].label}{' '}
                            {formatDistance(meters[side])}
                        </li>
                    ))}
            </ul>
        </div>
    );
}

function km(meters: number): string {
    return (meters / 1000).toFixed(0);
}
