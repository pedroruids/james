import { Head, Link, usePage } from '@inertiajs/react';
import {
    MapPin,
    PenLine,
    Route as RouteIcon,
    ShieldCheck,
    Upload,
} from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { FeedEntry } from '@/components/feed-entry';
import { Badge } from '@/components/ui/badge';
import { formatDistance, formatElevation } from '@/lib/format';
import { dashboard } from '@/routes';
import { index as moderationIndex } from '@/routes/admin/pois';
import {
    create as createItinerary,
    edit as planItinerary,
    index as itinerariesIndex,
    show as showItinerary,
} from '@/routes/itineraries';
import { create as proposePoi } from '@/routes/pois';
import {
    create as uploadTrack,
    editor as drawTrack,
    show as showTrack,
} from '@/routes/tracks';
import { cn } from '@/lib/utils';
import type { DashboardFeedEntry, ItineraryListItem } from '@/types';

type DashboardTrack = {
    id: number;
    name: string;
    activity_label: string;
    distance_m: number;
    elevation_gain_m: number | null;
    created_at: string | null;
};

type Props = {
    stats: {
        tracks: number;
        distance_m: number;
        elevation_gain_m: number;
        itineraries: number;
        pois: number;
    };
    myItineraries: ItineraryListItem[];
    shared: ItineraryListItem[];
    feed: DashboardFeedEntry[];
    discover: ItineraryListItem[];
    tracks: DashboardTrack[];
    moderation: { pois: number; claims: number } | null;
};

export default function Dashboard({
    stats,
    myItineraries,
    shared,
    feed,
    discover,
    tracks,
    moderation,
}: Props) {
    const { auth } = usePage().props;
    const firstName = auth.user?.name.split(' ')[0] ?? '';
    const waiting = moderation ? moderation.pois + moderation.claims : 0;

    return (
        <>
            <Head title="Dashboard" />

            <div className="flex flex-col gap-8 p-4 md:p-6">
                <header className="flex flex-col gap-4 rounded-2xl bg-forest p-6 text-white md:p-8">
                    <div>
                        <h1 className="font-display text-3xl font-bold md:text-4xl">
                            Olá, {firstName}
                        </h1>
                        <p className="text-white/80">
                            Para onde vamos a seguir?
                        </p>
                    </div>
                    <dl className="grid grid-cols-2 gap-4 sm:grid-cols-4">
                        <Stat
                            label="Os teus trilhos"
                            value={String(stats.tracks)}
                        />
                        <Stat
                            label="Distância"
                            value={formatDistance(stats.distance_m)}
                        />
                        <Stat
                            label="Subida"
                            value={formatElevation(stats.elevation_gain_m)}
                        />
                        <Stat label="Rotas" value={String(stats.itineraries)} />
                    </dl>
                </header>

                {moderation && waiting > 0 && (
                    <Link
                        href={moderationIndex()}
                        className="flex items-center gap-3 rounded-xl border border-caminho bg-caminho/15 p-4 hover:bg-caminho/25"
                    >
                        <ShieldCheck className="size-5 shrink-0 text-forest" />
                        <span>
                            <strong>Moderação:</strong>{' '}
                            {plural(
                                moderation.pois,
                                'POI proposto',
                                'POIs propostos',
                            )}{' '}
                            e{' '}
                            {plural(
                                moderation.claims,
                                'pedido de dono',
                                'pedidos de donos',
                            )}{' '}
                            à espera.
                        </span>
                    </Link>
                )}

                <section aria-labelledby="atalhos">
                    <h2 id="atalhos" className="sr-only">
                        Atalhos
                    </h2>
                    <ul className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                        <Shortcut
                            href={createItinerary().url}
                            icon={<RouteIcon />}
                            title="Planear rota"
                            text="Etapas, variantes e feed"
                        />
                        <Shortcut
                            href={drawTrack().url}
                            icon={<PenLine />}
                            title="Desenhar trilho"
                            text="Reutiliza troços de outros"
                        />
                        <Shortcut
                            href={uploadTrack().url}
                            icon={<Upload />}
                            title="Carregar trilho"
                            text="GPX ou FIT"
                        />
                        <Shortcut
                            href={proposePoi().url}
                            icon={<MapPin />}
                            title="Propor ponto"
                            text="Albergue, fonte, café…"
                        />
                    </ul>
                </section>

                <div className="grid gap-8 xl:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)]">
                    <section className="flex flex-col gap-3">
                        <SectionHeader
                            title="As tuas rotas"
                            href={itinerariesIndex().url}
                            link="Todas as rotas"
                        />
                        {myItineraries.length === 0 ? (
                            <Empty>
                                Ainda não tens rotas.{' '}
                                <Link
                                    href={createItinerary()}
                                    className="font-semibold text-forest underline"
                                >
                                    Planeia a primeira
                                </Link>
                                .
                            </Empty>
                        ) : (
                            <ul className="grid gap-3 sm:grid-cols-2">
                                {myItineraries.map((itinerary) => (
                                    <li key={itinerary.id}>
                                        <ItineraryCard
                                            itinerary={itinerary}
                                            mine
                                        />
                                    </li>
                                ))}
                            </ul>
                        )}

                        {shared.length > 0 && (
                            <>
                                <SectionHeader title="Partilhadas contigo" />
                                <ul className="grid gap-3 sm:grid-cols-2">
                                    {shared.map((itinerary) => (
                                        <li key={itinerary.id}>
                                            <ItineraryCard
                                                itinerary={itinerary}
                                            />
                                        </li>
                                    ))}
                                </ul>
                            </>
                        )}

                        {discover.length > 0 && (
                            <>
                                <SectionHeader title="Para descobrir" />
                                <ul className="grid gap-3 sm:grid-cols-2">
                                    {discover.map((itinerary) => (
                                        <li key={itinerary.id}>
                                            <ItineraryCard
                                                itinerary={itinerary}
                                            />
                                        </li>
                                    ))}
                                </ul>
                            </>
                        )}
                    </section>

                    <div className="flex flex-col gap-8">
                        <RoutesFeed feed={feed} />

                        <section className="flex flex-col gap-3">
                            <SectionHeader title="Os teus últimos trilhos" />
                            {tracks.length === 0 ? (
                                <Empty>
                                    Ainda não tens trilhos. Carrega um GPX ou
                                    desenha um a partir de trilhos de outros.
                                </Empty>
                            ) : (
                                <ul className="divide-y rounded-xl border bg-card">
                                    {tracks.map((track) => (
                                        <li key={track.id}>
                                            <Link
                                                href={showTrack(track.id)}
                                                className="flex items-center gap-3 p-3 hover:bg-muted"
                                            >
                                                <span className="min-w-0 flex-1">
                                                    <span className="block truncate font-medium">
                                                        {track.name}
                                                    </span>
                                                    <span className="text-sm text-muted-foreground">
                                                        {track.activity_label} ·
                                                        ↑{' '}
                                                        {formatElevation(
                                                            track.elevation_gain_m,
                                                        )}
                                                    </span>
                                                </span>
                                                <span className="font-display font-bold">
                                                    {formatDistance(
                                                        track.distance_m,
                                                    )}
                                                </span>
                                            </Link>
                                        </li>
                                    ))}
                                </ul>
                            )}
                            {stats.pois > 0 && (
                                <p className="text-sm text-muted-foreground">
                                    Já propuseste{' '}
                                    {plural(stats.pois, 'ponto', 'pontos')} de
                                    interesse.
                                </p>
                            )}
                        </section>
                    </div>
                </div>
            </div>
        </>
    );
}

type FeedFilter = 'all' | DashboardFeedEntry['source'];

const feedFilters: { key: FeedFilter; label: string }[] = [
    { key: 'all', label: 'Tudo' },
    { key: 'mine', label: 'As minhas' },
    { key: 'shared', label: 'Partilhadas' },
    { key: 'public', label: 'Públicas' },
];

/** Últimas notas, POIs e fotos das rotas: minhas, partilhadas comigo e públicas. */
function RoutesFeed({ feed }: { feed: DashboardFeedEntry[] }) {
    const [filter, setFilter] = useState<FeedFilter>('all');
    const visible = (
        filter === 'all' ? feed : feed.filter((e) => e.source === filter)
    ).slice(0, 15);

    return (
        <section className="flex flex-col gap-3">
            <SectionHeader title="Feed das rotas" />
            <div
                role="tablist"
                aria-label="Origem do feed"
                className="flex flex-wrap gap-1.5"
            >
                {feedFilters.map((f) => (
                    <button
                        key={f.key}
                        type="button"
                        role="tab"
                        aria-selected={filter === f.key}
                        onClick={() => setFilter(f.key)}
                        className={cn(
                            'min-h-8 rounded-full border px-3 text-sm font-semibold',
                            filter === f.key
                                ? 'border-forest bg-forest text-white'
                                : 'bg-card text-muted-foreground hover:border-forest',
                        )}
                    >
                        {f.label}
                    </button>
                ))}
            </div>
            {visible.length === 0 ? (
                <Empty>
                    Ainda não há novidades aqui. As notas, POIs e fotos das tuas
                    rotas, das que partilham contigo e das públicas aparecem
                    neste feed.
                </Empty>
            ) : (
                <div className="flex flex-col gap-3">
                    {visible.map((entry) => (
                        <FeedEntry
                            key={entry.id}
                            entry={entry}
                            itinerary={entry.itinerary}
                        />
                    ))}
                </div>
            )}
        </section>
    );
}

function plural(n: number, one: string, many: string): string {
    return `${n} ${n === 1 ? one : many}`;
}

function Stat({ label, value }: { label: string; value: string }) {
    return (
        <div>
            <dt className="text-sm text-white/70">{label}</dt>
            <dd className="font-display text-2xl font-bold">{value}</dd>
        </div>
    );
}

function Shortcut({
    href,
    icon,
    title,
    text,
}: {
    href: string;
    icon: ReactNode;
    title: string;
    text: string;
}) {
    return (
        <li>
            <Link
                href={href}
                className="flex h-full items-start gap-3 rounded-xl border bg-card p-4 transition hover:border-forest"
            >
                <span className="flex size-10 shrink-0 items-center justify-center rounded-full bg-caminho/20 text-forest [&_svg]:size-5">
                    {icon}
                </span>
                <span>
                    <span className="block font-semibold">{title}</span>
                    <span className="text-sm text-muted-foreground">
                        {text}
                    </span>
                </span>
            </Link>
        </li>
    );
}

function SectionHeader({
    title,
    href,
    link,
}: {
    title: string;
    href?: string;
    link?: string;
}) {
    return (
        <div className="flex items-baseline justify-between gap-2">
            <h2 className="font-display text-xl font-bold">{title}</h2>
            {href && link && (
                <Link
                    href={href}
                    className="text-sm font-semibold text-forest hover:underline"
                >
                    {link}
                </Link>
            )}
        </div>
    );
}

function Empty({ children }: { children: ReactNode }) {
    return (
        <p className="rounded-xl border border-dashed bg-card p-6 text-center text-muted-foreground">
            {children}
        </p>
    );
}

function ItineraryCard({
    itinerary,
    mine = false,
}: {
    itinerary: ItineraryListItem;
    mine?: boolean;
}) {
    return (
        <div className="flex h-full flex-col gap-2 rounded-xl border bg-card p-4">
            <div className="flex items-start justify-between gap-2">
                <Link
                    href={showItinerary(itinerary.slug)}
                    className="font-display text-lg leading-tight font-bold hover:underline"
                >
                    {itinerary.name}
                </Link>
                <Badge variant="secondary">{itinerary.activity_label}</Badge>
            </div>
            <p className="text-sm text-muted-foreground">
                {formatDistance(itinerary.distance_m)} ·{' '}
                {plural(itinerary.stages_count, 'dia', 'dias')}
                {itinerary.optional_count > 0 &&
                    ` · ${plural(itinerary.optional_count, 'variante', 'variantes')}`}
                {!mine && itinerary.user && ` · por ${itinerary.user.name}`}
            </p>
            {mine && (
                <div className="mt-auto flex gap-3 pt-1 text-sm font-semibold">
                    <Link
                        href={planItinerary(itinerary.slug)}
                        className="text-forest hover:underline"
                    >
                        Planear
                    </Link>
                    <Link
                        href={showItinerary(itinerary.slug)}
                        className="text-muted-foreground hover:underline"
                    >
                        Ver
                    </Link>
                </div>
            )}
        </div>
    );
}

Dashboard.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: dashboard(),
        },
    ],
};
