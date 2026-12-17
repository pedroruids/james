import { Link, router } from '@inertiajs/react';
import { MapPin, Trash2 } from 'lucide-react';
import ItineraryEntryController from '@/actions/App/Http/Controllers/ItineraryEntryController';
import { entryStyles, formatDate } from '@/lib/itinerary';
import { show } from '@/routes/itineraries';
import type { ItineraryEntry } from '@/types';

type Props = {
    entry: ItineraryEntry;
    /** Por omissão, quem pode apagar vem do servidor (`can_delete`). */
    canDelete?: boolean;
    onLocate?: (entry: ItineraryEntry) => void;
    compact?: boolean;
    /** Mostra a rota da entrada (feed do dashboard). */
    itinerary?: { slug: string; name: string };
};

export function FeedEntry({
    entry,
    canDelete = entry.can_delete,
    onLocate,
    compact = false,
    itinerary,
}: Props) {
    const style = entryStyles[entry.type];

    const remove = () => {
        if (confirm('Apagar esta entrada do feed?')) {
            router.delete(ItineraryEntryController.destroy.url(entry.id), {
                preserveScroll: true,
            });
        }
    };

    return (
        <article
            className={
                compact
                    ? 'flex flex-col gap-1 border-b pb-3 last:border-0'
                    : 'flex flex-col gap-2 rounded-2xl border bg-card p-4'
            }
        >
            {itinerary && (
                <Link
                    href={show(itinerary.slug)}
                    className="truncate text-xs font-bold tracking-wide text-forest uppercase hover:underline"
                >
                    {itinerary.name}
                </Link>
            )}
            <div className="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs">
                <span
                    className="rounded-md px-1.5 py-0.5 font-bold"
                    style={{ color: style.fg, background: style.bg }}
                >
                    {style.label}
                </span>
                {entry.leg_label && (
                    <span className="font-semibold">{entry.leg_label}</span>
                )}
                {entry.poi && (
                    <span className="text-muted-foreground">
                        · {entry.poi.category}
                        {entry.poi.status === 'pending' && ' (por aprovar)'}
                    </span>
                )}
                <span className="ml-auto text-muted-foreground">
                    {entry.user.name} · {formatDate(entry.created_at)}
                </span>
            </div>

            <div className="flex items-start gap-2">
                <h3 className="flex-1 text-sm font-semibold">{entry.title}</h3>
                {entry.lat !== null && onLocate && (
                    <button
                        type="button"
                        onClick={() => onLocate(entry)}
                        aria-label="Ver no mapa"
                        className="text-muted-foreground hover:text-forest"
                    >
                        <MapPin className="size-4" />
                    </button>
                )}
                {canDelete && (
                    <button
                        type="button"
                        onClick={remove}
                        aria-label="Apagar entrada"
                        className="text-muted-foreground hover:text-destructive"
                    >
                        <Trash2 className="size-4" />
                    </button>
                )}
            </div>

            {entry.body && (
                <p className="text-sm leading-relaxed whitespace-pre-line text-muted-foreground">
                    {entry.body}
                </p>
            )}

            {entry.photo_url && (
                <img
                    src={entry.photo_url}
                    alt={entry.title ?? 'Foto da rota'}
                    loading="lazy"
                    className="max-h-80 w-full rounded-xl object-cover"
                />
            )}
        </article>
    );
}
