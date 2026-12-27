import { Head, Link, router } from '@inertiajs/react';
import { Download, PenLine, Plus, Search, Upload } from 'lucide-react';
import type { ReactNode } from 'react';
import { useRef } from 'react';
import { ActivityMark } from '@/components/activity-mark';
import { SendToDevice } from '@/components/send-to-device';
import { TrackShape } from '@/components/track-shape';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDistance, formatElevation } from '@/lib/format';
import { cn } from '@/lib/utils';
import { library } from '@/routes';
import {
    create as createItinerary,
    download as itineraryGpx,
    edit as planItinerary,
    show as showItinerary,
} from '@/routes/itineraries';
import { course as legCourse } from '@/routes/itineraries/legs';
import {
    create as uploadTrack,
    editor as drawTrack,
    gpx as trackGpx,
    show as showTrack,
    course as trackCourse,
} from '@/routes/tracks';
import type { ItineraryListItem, Track } from '@/types';

type View = 'trilhos' | 'rotas';

type Page<T> = { data: T[]; prev: string | null; next: string | null };

type MyTrack = Track & { itineraries: { slug: string; name: string }[] };

type MyItinerary = ItineraryListItem & {
    mine: boolean;
    can_plan: boolean;
    legs: {
        id: number;
        label: string;
        name: string;
        distance_m: number;
        /** null: trilho privado de outra pessoa. */
        track_id: number | null;
    }[];
};

type Props = {
    view: View;
    q: string;
    counts: { tracks: number; itineraries: number };
    tracks: Page<MyTrack> | null;
    itineraries: Page<MyItinerary> | null;
};

function libraryUrl(view: View, q = ''): string {
    return library({
        query: {
            ver: view === 'rotas' ? 'rotas' : undefined,
            q: q || undefined,
        },
    }).url;
}

export default function MyLibrary({
    view,
    q,
    counts,
    tracks,
    itineraries,
}: Props) {
    const page = tracks ?? itineraries;

    return (
        <>
            <Head title="Os meus trilhos e rotas" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <header className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h1 className="font-display text-3xl font-bold">
                            Os meus trilhos e rotas
                        </h1>
                        <p className="text-muted-foreground">
                            Descarrega o GPX e importa-o na app do teu aparelho.
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {view === 'trilhos' ? (
                            <>
                                <Button variant="outline" asChild>
                                    <Link href={drawTrack()}>
                                        <PenLine /> Desenhar
                                    </Link>
                                </Button>
                                <Button asChild>
                                    <Link href={uploadTrack()}>
                                        <Upload /> Carregar trilho
                                    </Link>
                                </Button>
                            </>
                        ) : (
                            <Button asChild>
                                <Link href={createItinerary()}>
                                    <Plus /> Planear rota
                                </Link>
                            </Button>
                        )}
                    </div>
                </header>

                <div className="flex flex-wrap items-center justify-between gap-3">
                    <nav
                        aria-label="O que ver"
                        className="flex gap-1 rounded-lg bg-muted p-1"
                    >
                        <Tab active={view === 'trilhos'} view="trilhos">
                            Trilhos ({counts.tracks})
                        </Tab>
                        <Tab active={view === 'rotas'} view="rotas">
                            Rotas ({counts.itineraries})
                        </Tab>
                    </nav>
                    {/* A chave limpa o campo ao mudar de separador. */}
                    <SearchBox key={view} view={view} q={q} />
                </div>

                {page?.data.length === 0 && (
                    <p className="rounded-xl border border-dashed bg-card p-10 text-center text-muted-foreground">
                        {q
                            ? `Nada com “${q}” no nome.`
                            : view === 'trilhos'
                              ? 'Ainda não tens trilhos. Carrega um GPX ou FIT, ou desenha o primeiro.'
                              : 'Ainda não tens rotas. Planeia a primeira ou parte de um Caminho de Santiago.'}
                    </p>
                )}

                {!!tracks?.data.length && (
                    <ul className="divide-y rounded-xl border bg-card">
                        {tracks.data.map((track) => (
                            <TrackRow key={track.id} track={track} />
                        ))}
                    </ul>
                )}

                {!!itineraries?.data.length && (
                    <ul className="grid items-start gap-4 lg:grid-cols-2">
                        {itineraries.data.map((itinerary) => (
                            <ItineraryCard
                                key={itinerary.id}
                                itinerary={itinerary}
                            />
                        ))}
                    </ul>
                )}

                {page && (page.prev || page.next) && (
                    <nav
                        aria-label="Páginas"
                        className="flex justify-between font-semibold text-forest"
                    >
                        {page.prev ? (
                            <Link href={page.prev}>← Anteriores</Link>
                        ) : (
                            <span />
                        )}
                        {page.next && <Link href={page.next}>Seguintes →</Link>}
                    </nav>
                )}
            </div>
        </>
    );
}

MyLibrary.layout = {
    breadcrumbs: [{ title: 'Os meus trilhos e rotas', href: library() }],
};

function Tab({
    active,
    view,
    children,
}: {
    active: boolean;
    view: View;
    children: ReactNode;
}) {
    return (
        <Link
            href={libraryUrl(view)}
            aria-current={active ? 'page' : undefined}
            className={cn(
                'rounded-md px-4 py-1.5 text-sm font-semibold',
                active
                    ? 'bg-card text-foreground shadow-xs'
                    : 'text-muted-foreground hover:text-foreground',
            )}
        >
            {children}
        </Link>
    );
}

function SearchBox({ view, q }: { view: View; q: string }) {
    const timer = useRef<ReturnType<typeof setTimeout>>(undefined);
    const input = useRef<HTMLInputElement>(null);

    const search = (text: string) => {
        clearTimeout(timer.current);
        router.get(
            libraryUrl(view, text.trim()),
            {},
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    return (
        <form
            role="search"
            className="relative w-full sm:w-72"
            onSubmit={(e) => {
                e.preventDefault();
                search(input.current?.value ?? '');
            }}
        >
            <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
            <Input
                ref={input}
                type="search"
                name="q"
                defaultValue={q}
                aria-label="Procurar pelo nome"
                placeholder="Procurar pelo nome"
                maxLength={100}
                className="bg-card pl-9"
                onChange={(e) => {
                    const text = e.target.value;
                    clearTimeout(timer.current);
                    timer.current = setTimeout(() => search(text), 300);
                }}
            />
        </form>
    );
}

function TrackRow({ track }: { track: MyTrack }) {
    const date = track.started_at ?? track.created_at;

    return (
        <li className="flex items-center gap-3 p-3 sm:gap-4">
            <Link
                href={showTrack(track.id)}
                tabIndex={-1}
                aria-hidden
                className="shrink-0 rounded-lg bg-muted"
            >
                {track.geometry && (
                    <TrackShape
                        geometry={track.geometry}
                        className="size-14 sm:size-16"
                    />
                )}
            </Link>
            <div className="min-w-0 flex-1">
                <div className="flex items-center gap-2">
                    <ActivityMark type={track.activity_type} />
                    <Link
                        href={showTrack(track.id)}
                        className="min-w-0 font-semibold hover:underline sm:truncate"
                    >
                        {track.name}
                    </Link>
                    {track.visibility === 'private' && (
                        <Badge variant="outline" className="shrink-0">
                            Privado
                        </Badge>
                    )}
                </div>
                <p className="text-sm text-muted-foreground">
                    {track.activity_label} · {formatDistance(track.distance_m)}{' '}
                    ·{' '}
                    <span className="whitespace-nowrap">
                        ↑ {formatElevation(track.elevation_gain_m)}
                    </span>
                    {date && ` · ${new Date(date).toLocaleDateString('pt-PT')}`}
                </p>
                {track.itineraries.length > 0 && (
                    <p className="truncate text-sm text-muted-foreground">
                        Na rota{' '}
                        {track.itineraries.map((itinerary, i) => (
                            <span key={itinerary.slug}>
                                {i > 0 && ', '}
                                <Link
                                    href={showItinerary(itinerary.slug)}
                                    className="font-medium text-forest hover:underline"
                                >
                                    {itinerary.name}
                                </Link>
                            </span>
                        ))}
                    </p>
                )}
            </div>
            <div className="flex flex-col gap-2">
                <SendToDevice
                    compactFor={track.name}
                    courses={[
                        {
                            key: track.id,
                            label: track.name,
                            places: 0,
                            url: (format) =>
                                trackCourse.url([track.id, format]),
                        },
                    ]}
                    isPublic={track.visibility === 'public'}
                />
                <GpxButton
                    href={trackGpx.url(track.id)}
                    label={`Descarregar o GPX de ${track.name}`}
                />
            </div>
        </li>
    );
}

function ItineraryCard({ itinerary }: { itinerary: MyItinerary }) {
    return (
        <li className="flex flex-col gap-3 rounded-xl border bg-card p-4">
            <div className="flex items-start gap-3">
                <ActivityMark
                    type={itinerary.activity_type}
                    className="mt-0.5 size-6"
                />
                <div className="min-w-0 flex-1">
                    <Link
                        href={showItinerary(itinerary.slug)}
                        className="font-display text-lg leading-tight font-bold hover:underline"
                    >
                        {itinerary.name}
                    </Link>
                    <p className="text-sm text-muted-foreground">
                        {formatDistance(itinerary.distance_m)} ·{' '}
                        {plural(itinerary.stages_count, 'dia', 'dias')}
                        {itinerary.optional_count > 0 &&
                            ` · ${plural(itinerary.optional_count, 'variante', 'variantes')}`}
                        {itinerary.starts_on &&
                            ` · parte a ${new Date(`${itinerary.starts_on}T00:00`).toLocaleDateString('pt-PT')}`}
                    </p>
                    <div className="mt-1 flex flex-wrap gap-1 empty:hidden">
                        {!itinerary.mine && (
                            <Badge variant="secondary">
                                Partilhada por {itinerary.user?.name}
                            </Badge>
                        )}
                        {itinerary.visibility !== 'public' && (
                            <Badge variant="outline">
                                {itinerary.visibility === 'private'
                                    ? 'Privada'
                                    : 'Por link'}
                            </Badge>
                        )}
                    </div>
                </div>
                {itinerary.legs.length > 0 && (
                    <div className="flex flex-col gap-2">
                        <SendToDevice
                            compactFor={itinerary.name}
                            courses={itinerary.legs.map((leg) => ({
                                key: leg.id,
                                label: `${leg.label}: ${leg.name}`,
                                places: 0,
                                url: (format) =>
                                    legCourse.url([
                                        itinerary.slug,
                                        leg.id,
                                        format,
                                    ]),
                            }))}
                            isPublic={itinerary.visibility === 'public'}
                        />
                        <GpxButton
                            href={itineraryGpx.url(itinerary.slug)}
                            label={`Descarregar o GPX de ${itinerary.name}`}
                        />
                    </div>
                )}
            </div>

            {itinerary.legs.length > 1 && (
                <details className="rounded-lg border">
                    <summary className="cursor-pointer px-3 py-2 text-sm font-semibold text-forest">
                        GPX dia a dia
                    </summary>
                    <ul className="max-h-80 divide-y overflow-y-auto border-t">
                        {itinerary.legs.map((leg) => (
                            <li
                                key={leg.id}
                                className="flex items-center gap-3 px-3 py-2 text-sm"
                            >
                                <span className="min-w-0 flex-1">
                                    <span className="block text-muted-foreground">
                                        {leg.label} ·{' '}
                                        {formatDistance(leg.distance_m)}
                                    </span>
                                    <span className="block truncate font-medium">
                                        {leg.name}
                                    </span>
                                </span>
                                {leg.track_id === null ? (
                                    <span className="text-muted-foreground">
                                        Só no GPX da rota
                                    </span>
                                ) : (
                                    <GpxButton
                                        href={trackGpx.url(leg.track_id)}
                                        label={`Descarregar o GPX de ${leg.label}, ${leg.name}`}
                                    />
                                )}
                            </li>
                        ))}
                    </ul>
                </details>
            )}

            {itinerary.can_plan && (
                <Link
                    href={planItinerary(itinerary.slug)}
                    className="self-start text-sm font-semibold text-forest hover:underline"
                >
                    Planear
                </Link>
            )}
        </li>
    );
}

function GpxButton({ href, label }: { href: string; label: string }) {
    return (
        <Button variant="outline" size="sm" className="shrink-0" asChild>
            <a href={href} aria-label={label}>
                <Download /> GPX
            </a>
        </Button>
    );
}

function plural(n: number, one: string, many: string): string {
    return `${n} ${n === 1 ? one : many}`;
}
