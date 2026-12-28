import { Head, Link } from '@inertiajs/react';
import { ArrowRight, Rss } from 'lucide-react';
import type { ReactNode } from 'react';
import { FeedComposer } from '@/components/feed-composer';
import { FeedEntry } from '@/components/feed-entry';
import { Badge } from '@/components/ui/badge';
import { formatDistance } from '@/lib/format';
import { formatDate } from '@/lib/itinerary';
import { cn } from '@/lib/utils';
import { feed } from '@/routes';
import { show } from '@/routes/itineraries';
import type {
    DashboardFeedEntry,
    ItineraryListItem,
    ItinerarySummary,
} from '@/types';

type Source = DashboardFeedEntry['source'];

type FeedItinerary = ItineraryListItem & {
    source: Source;
    entries_count: number;
    last_activity_at: string | null;
};

type Props = {
    filters: { origem: Source | null; rota: string | null };
    itineraries: FeedItinerary[];
    selected: (ItinerarySummary & { can_post: boolean }) | null;
    entries: {
        data: DashboardFeedEntry[];
        next_page_url: string | null;
        prev_page_url: string | null;
    };
};

const sources: { key: Source | null; label: string }[] = [
    { key: null, label: 'Todas' },
    { key: 'mine', label: 'Minhas' },
    { key: 'shared', label: 'Partilhadas' },
    { key: 'public', label: 'Públicas' },
];

const sourceLabels: Record<Source, string> = {
    mine: 'Minha',
    shared: 'Partilhada',
    public: 'Pública',
};

/**
 * Feed das rotas: à esquerda as rotas (minhas, partilhadas e públicas), à
 * direita as notas, fotos e POIs, com gostos e comentários.
 */
export default function Feed({
    filters,
    itineraries,
    selected,
    entries,
}: Props) {
    const query = (
        rota: string | null,
        origem: Source | null = filters.origem,
    ) => ({
        query: {
            ...(origem ? { origem } : {}),
            ...(rota ? { rota } : {}),
        },
    });

    return (
        <>
            <Head title="Novidades" />

            <div className="mx-auto flex w-full max-w-6xl flex-col gap-6 p-4 md:p-6 lg:flex-row lg:items-start">
                {/* Rotas */}
                <aside className="flex flex-col gap-3 lg:sticky lg:top-4 lg:w-80 lg:shrink-0">
                    <h1 className="font-display text-3xl font-bold">
                        Novidades
                    </h1>
                    <div
                        role="tablist"
                        aria-label="Que rotas"
                        className="flex flex-wrap gap-1.5"
                    >
                        {sources.map((s) => (
                            <Link
                                key={s.label}
                                href={feed(query(null, s.key))}
                                role="tab"
                                aria-selected={filters.origem === s.key}
                                preserveScroll
                                className={cn(
                                    'flex min-h-8 items-center rounded-full border px-3 text-sm font-semibold',
                                    filters.origem === s.key
                                        ? 'border-forest bg-forest text-white'
                                        : 'bg-card text-muted-foreground hover:border-forest',
                                )}
                            >
                                {s.label}
                            </Link>
                        ))}
                    </div>

                    <nav
                        aria-label="Rotas"
                        className="flex flex-col gap-1.5 lg:max-h-[calc(100svh-12rem)] lg:overflow-y-auto"
                    >
                        <RouteLink
                            href={feed(query(null)).url}
                            active={selected === null}
                        >
                            <span className="flex items-center gap-2 font-semibold">
                                <Rss className="size-4 text-forest" /> Todas as
                                rotas
                            </span>
                        </RouteLink>
                        {itineraries.length === 0 && (
                            <p className="rounded-xl border border-dashed p-4 text-sm text-muted-foreground">
                                Ainda não há rotas aqui.
                            </p>
                        )}
                        {itineraries.map((itinerary) => (
                            <RouteLink
                                key={itinerary.id}
                                href={feed(query(itinerary.slug)).url}
                                active={selected?.slug === itinerary.slug}
                            >
                                <span className="flex items-start justify-between gap-2">
                                    <span className="leading-tight font-semibold">
                                        {itinerary.name}
                                    </span>
                                    <Badge
                                        variant="outline"
                                        className="shrink-0"
                                    >
                                        {sourceLabels[itinerary.source]}
                                    </Badge>
                                </span>
                                <span className="text-xs text-muted-foreground">
                                    {itinerary.stages_count > 1
                                        ? `${itinerary.stages_count} dias`
                                        : itinerary.stages_count === 1
                                          ? '1 trilho'
                                          : 'sem trilhos'}{' '}
                                    · {formatDistance(itinerary.distance_m)}
                                    {itinerary.source !== 'mine' &&
                                        itinerary.user &&
                                        ` · ${itinerary.user.name}`}
                                </span>
                                <span className="text-xs text-muted-foreground">
                                    {itinerary.entries_count === 0
                                        ? 'Feed vazio'
                                        : `${itinerary.entries_count} ${itinerary.entries_count === 1 ? 'publicação' : 'publicações'} · ${formatDate(itinerary.last_activity_at)}`}
                                </span>
                            </RouteLink>
                        ))}
                    </nav>
                </aside>

                {/* Feed */}
                <main className="flex min-w-0 flex-1 flex-col gap-4">
                    {selected && (
                        <div className="flex flex-wrap items-end justify-between gap-2 rounded-2xl bg-forest p-5 text-white">
                            <div>
                                <div className="text-xs font-bold tracking-wider text-caminho uppercase">
                                    {selected.activity_label}
                                </div>
                                <h2 className="font-display text-2xl leading-tight font-bold">
                                    {selected.name}
                                </h2>
                                {selected.user && (
                                    <p className="text-sm text-white/75">
                                        por {selected.user.name}
                                    </p>
                                )}
                            </div>
                            <Link
                                href={show(selected.slug)}
                                className="flex items-center gap-1 text-sm font-semibold text-caminho hover:underline"
                            >
                                Abrir rota <ArrowRight className="size-4" />
                            </Link>
                        </div>
                    )}

                    {selected?.can_post && (
                        <FeedComposer
                            itinerary={selected}
                            leg={null}
                            poiCategories={[]}
                            point={null}
                            onClearPoint={() => {}}
                            allowPoi={false}
                        />
                    )}

                    {entries.data.length === 0 ? (
                        <p className="rounded-2xl border border-dashed bg-card p-8 text-center text-muted-foreground">
                            {selected
                                ? 'Ainda não há nada no feed desta rota.'
                                : 'Ainda não há novidades. Os trilhos carregados e as notas, fotos e sítios das tuas rotas, das partilhadas contigo e das públicas aparecem aqui.'}
                        </p>
                    ) : (
                        entries.data.map((entry) => (
                            <FeedEntry
                                key={entry.id}
                                entry={entry}
                                itinerary={
                                    selected
                                        ? undefined
                                        : (entry.itinerary ?? undefined)
                                }
                            />
                        ))
                    )}

                    {(entries.prev_page_url || entries.next_page_url) && (
                        <div className="flex justify-between gap-2 text-sm font-semibold">
                            {entries.prev_page_url ? (
                                <Link
                                    href={entries.prev_page_url}
                                    className="text-forest hover:underline"
                                >
                                    ← Mais recentes
                                </Link>
                            ) : (
                                <span />
                            )}
                            {entries.next_page_url && (
                                <Link
                                    href={entries.next_page_url}
                                    className="text-forest hover:underline"
                                >
                                    Mais antigas →
                                </Link>
                            )}
                        </div>
                    )}
                </main>
            </div>
        </>
    );
}

Feed.layout = {
    breadcrumbs: [{ title: 'Novidades', href: feed() }],
};

function RouteLink({
    href,
    active,
    children,
}: {
    href: string;
    active: boolean;
    children: ReactNode;
}) {
    return (
        <Link
            href={href}
            preserveScroll
            aria-current={active ? 'page' : undefined}
            className={cn(
                'flex flex-col gap-1 rounded-xl border-2 bg-card px-3 py-2.5 transition',
                active
                    ? 'border-forest'
                    : 'border-transparent hover:border-border',
            )}
        >
            {children}
        </Link>
    );
}
