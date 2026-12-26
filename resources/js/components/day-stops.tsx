import { Link } from '@inertiajs/react';
import { bookingLabel, stopColor } from '@/lib/stops';
import { cn } from '@/lib/utils';
import { plan } from '@/routes/itineraries';
import type { ItineraryLeg, ItineraryStop } from '@/types';

/** O que já está escolhido para um dia, em poucas linhas. */
export function DayStops({
    slug,
    leg,
    stops,
}: {
    slug: string;
    leg: ItineraryLeg;
    stops: ItineraryStop[];
}) {
    const mine = stops.filter((s) => s.leg_id === leg.id);

    if (mine.length === 0) {
        return null;
    }

    return (
        <Link
            href={plan(slug, { query: { dia: leg.day } })}
            className="ml-8 flex flex-col gap-1 rounded-xl bg-card px-3 py-2 text-sm hover:bg-accent"
        >
            {mine.map((stop) => (
                <span key={stop.id} className="flex items-center gap-2">
                    <span
                        className="size-2.5 shrink-0 rounded-full"
                        style={{ background: stopColor(stop.kind) }}
                    />
                    <span className="truncate">{stop.name}</span>
                    {stop.booking && (
                        <span
                            className={cn(
                                'ml-auto shrink-0 text-xs',
                                stop.booking === 'todo'
                                    ? 'font-semibold text-variant'
                                    : 'text-muted-foreground',
                            )}
                        >
                            {bookingLabel(stop)}
                        </span>
                    )}
                </span>
            ))}
        </Link>
    );
}
