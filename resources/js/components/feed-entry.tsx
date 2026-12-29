import { Form, Link, router } from '@inertiajs/react';
import {
    Flag,
    FlagOff,
    Lock,
    MapPin,
    MessageCircle,
    Send,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';
import FeedInteractionController from '@/actions/App/Http/Controllers/FeedInteractionController';
import InputError from '@/components/input-error';
import { SealButton } from '@/components/seal-button';
import { TrackShape } from '@/components/track-shape';
import { Input } from '@/components/ui/input';
import ItineraryEntryController from '@/actions/App/Http/Controllers/ItineraryEntryController';
import SealController from '@/actions/App/Http/Controllers/SealController';
import { formatDistance, formatDuration, formatElevation } from '@/lib/format';
import { entryStyles, formatDate, formatDateTime } from '@/lib/itinerary';
import { cn } from '@/lib/utils';
import { show } from '@/routes/itineraries';
import { show as showTrack } from '@/routes/tracks';
import type { FeedTrack, ItineraryEntry } from '@/types';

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

            {entry.track && <TrackCard track={entry.track} />}

            {!entry.track && (
                <div className="flex items-start gap-2">
                    <h3 className="flex-1 text-sm font-semibold">
                        {entry.title}
                    </h3>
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
            )}

            {entry.started_at && (
                <p className="flex items-center gap-1.5 text-sm">
                    <Flag className="size-4 text-forest" />
                    Partiu a {formatDateTime(entry.started_at)}
                </p>
            )}

            {entry.ended_at && (
                <p className="flex items-center gap-1.5 text-sm">
                    <FlagOff className="size-4 text-forest" />
                    Terminou a {formatDateTime(entry.ended_at)}
                </p>
            )}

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
                    className={cn(
                        'w-full rounded-xl object-cover',
                        compact ? 'max-h-60' : 'max-h-[28rem]',
                    )}
                />
            )}

            <Interactions entry={entry} compact={compact} />
        </article>
    );
}

/** Trilho carregado: desenho, nome e números, com ligação à página do trilho. */
function TrackCard({ track }: { track: FeedTrack }) {
    return (
        <Link
            href={showTrack(track.id)}
            className="group flex items-center gap-3 rounded-xl border bg-muted/40 p-2 transition hover:border-forest"
        >
            <div className="flex size-20 shrink-0 items-center justify-center rounded-lg bg-white">
                {track.geometry && (
                    <TrackShape
                        geometry={track.geometry}
                        className="size-full"
                    />
                )}
            </div>
            <div className="flex min-w-0 flex-1 flex-col gap-1">
                <h3 className="flex items-center gap-1.5 truncate text-sm font-semibold group-hover:underline">
                    {track.visibility === 'private' && (
                        <Lock
                            className="size-3.5 shrink-0 text-muted-foreground"
                            aria-label="Privado: só tu vês"
                        />
                    )}
                    <span className="truncate">{track.name}</span>
                </h3>
                <p className="text-xs text-muted-foreground">
                    {track.activity_label}
                </p>
                <dl className="flex flex-wrap gap-x-3 text-xs">
                    <div>
                        <dt className="sr-only">Distância</dt>
                        <dd className="font-semibold">
                            {formatDistance(track.distance_m)}
                        </dd>
                    </div>
                    <div>
                        <dt className="sr-only">Subida</dt>
                        <dd>↑ {formatElevation(track.elevation_gain_m)}</dd>
                    </div>
                    {track.duration_s !== null && (
                        <div>
                            <dt className="sr-only">Duração</dt>
                            <dd>{formatDuration(track.duration_s)}</dd>
                        </div>
                    )}
                </dl>
            </div>
        </Link>
    );
}

/** Carimbos e comentários de uma entrada. */
function Interactions({
    entry,
    compact,
}: {
    entry: ItineraryEntry;
    compact: boolean;
}) {
    const [open, setOpen] = useState(!compact && entry.comments.length > 0);
    const options = { preserveScroll: true, preserveState: true };

    return (
        <div className="flex flex-col gap-2">
            <div className="flex items-center gap-4 text-sm text-muted-foreground">
                <SealButton
                    seals={entry.seals}
                    canSeal={entry.can_seal}
                    url={SealController.entry.url(entry.id)}
                    seed={entry.id}
                    reason={
                        entry.can_interact ? undefined : 'Entra para carimbar.'
                    }
                />
                <button
                    type="button"
                    onClick={() => setOpen((v) => !v)}
                    aria-expanded={open}
                    className="flex min-h-8 items-center gap-1.5 font-semibold hover:text-forest"
                >
                    <MessageCircle className="size-4" />
                    {entry.comments.length > 0
                        ? entry.comments.length
                        : 'Comentar'}
                </button>
            </div>

            {open && (
                <div className="flex flex-col gap-2 border-t pt-2">
                    {entry.comments.map((comment) => (
                        <div key={comment.id} className="flex gap-2 text-sm">
                            <span className="flex size-7 shrink-0 items-center justify-center rounded-full bg-caminho/20 text-xs font-bold text-forest">
                                {comment.user.name.charAt(0).toUpperCase()}
                            </span>
                            <div className="min-w-0 flex-1 rounded-xl bg-muted/60 px-3 py-1.5">
                                <div className="flex items-baseline gap-2 text-xs">
                                    <span className="font-semibold">
                                        {comment.user.name}
                                    </span>
                                    <span className="text-muted-foreground">
                                        {formatDate(comment.created_at)}
                                    </span>
                                    {comment.can_delete && (
                                        <button
                                            type="button"
                                            aria-label="Apagar comentário"
                                            onClick={() => {
                                                if (
                                                    confirm(
                                                        'Apagar este comentário?',
                                                    )
                                                ) {
                                                    router.delete(
                                                        FeedInteractionController.destroyComment.url(
                                                            comment.id,
                                                        ),
                                                        options,
                                                    );
                                                }
                                            }}
                                            className="ml-auto text-muted-foreground hover:text-destructive"
                                        >
                                            <Trash2 className="size-3.5" />
                                        </button>
                                    )}
                                </div>
                                <p className="whitespace-pre-line">
                                    {comment.body}
                                </p>
                                <div className="text-xs text-muted-foreground">
                                    <SealButton
                                        seals={comment.seals}
                                        canSeal={comment.can_seal}
                                        url={SealController.comment.url(
                                            comment.id,
                                        )}
                                        seed={comment.id}
                                        reason={
                                            entry.can_interact
                                                ? undefined
                                                : 'Entra para carimbar.'
                                        }
                                        className="min-h-6"
                                    />
                                </div>
                            </div>
                        </div>
                    ))}

                    {entry.can_interact ? (
                        <Form
                            {...FeedInteractionController.comment.form(
                                entry.id,
                            )}
                            options={options}
                            resetOnSuccess
                            className="flex flex-col gap-1"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <div className="flex gap-1.5">
                                        <Input
                                            name="body"
                                            required
                                            maxLength={2000}
                                            placeholder="Escreve um comentário…"
                                            aria-label="Comentário"
                                            className="h-9"
                                        />
                                        <button
                                            type="submit"
                                            disabled={processing}
                                            aria-label="Enviar comentário"
                                            className="flex size-9 shrink-0 items-center justify-center rounded-md bg-forest text-white disabled:opacity-60"
                                        >
                                            <Send className="size-4" />
                                        </button>
                                    </div>
                                    <InputError message={errors.body} />
                                </>
                            )}
                        </Form>
                    ) : (
                        entry.comments.length === 0 && (
                            <p className="text-xs text-muted-foreground">
                                Entra para comentar.
                            </p>
                        )
                    )}
                </div>
            )}
        </div>
    );
}
