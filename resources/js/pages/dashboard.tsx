import { Head, Link } from '@inertiajs/react';
import {
    BedDouble,
    Compass,
    Flag,
    MessageSquareText,
    Plus,
    Route as RouteIcon,
    ShieldCheck,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { ActivityMark } from '@/components/activity-mark';
import { FeedEntry } from '@/components/feed-entry';
import { LegsMap } from '@/components/legs-map';
import { ListRow, RowIcon } from '@/components/list-row';
import { Button } from '@/components/ui/button';
import { WeatherAlerts } from '@/components/weather/weather-alerts';
import { WeatherBadge } from '@/components/weather/weather-badge';
import { useRouteWeather } from '@/hooks/use-weather';
import { formatDistance, formatElevation } from '@/lib/format';
import { stageDate } from '@/lib/itinerary';
import { routeUrl } from '@/lib/route-tabs';
import { cn } from '@/lib/utils';
import { daysUntil, longDate } from '@/lib/weather';
import { create, dashboard, explore, feed, library } from '@/routes';
import { index as moderationIndex } from '@/routes/admin/pois';
import {
    show as showItinerary,
    weather as routeWeather,
} from '@/routes/itineraries';
import { show as showTrack } from '@/routes/tracks';
import type {
    DashboardFeedEntry,
    Itinerary,
    ItineraryListItem,
    ItinerarySummary,
    RoutePhase,
} from '@/types';

type NextRoute = ItinerarySummary &
    Pick<Itinerary, 'totals' | 'legs'> & {
        phase: RoutePhase;
        can_edit: boolean;
        /** Dias sem sítio para dormir; 0 nas rotas de um dia. */
        without_bed: number;
    };

type Recent =
    | { kind: 'itinerary'; itinerary: ItineraryListItem }
    | {
          kind: 'track';
          track: {
              id: number;
              name: string;
              activity_type: string;
              distance_m: number;
              visibility: 'public' | 'private';
          };
      };

type Source = DashboardFeedEntry['source'];

type Props = {
    next: NextRoute | null;
    source: Source | null;
    feed: DashboardFeedEntry[];
    recent: Recent[];
    moderation: { pois: number; claims: number } | null;
};

const sources: { key: Source | null; label: string }[] = [
    { key: null, label: 'Tudo' },
    { key: 'shared', label: 'Partilhadas comigo' },
    { key: 'public', label: 'Públicas' },
];

export default function Dashboard({
    next,
    source,
    feed: entries,
    recent,
    moderation,
}: Props) {
    const waiting = moderation ? moderation.pois + moderation.claims : 0;

    return (
        <>
            <Head title="Início" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                {moderation && waiting > 0 && (
                    <Link
                        href={moderationIndex()}
                        className="flex items-center gap-3 rounded-xl border border-caminho bg-caminho/15 p-3 hover:bg-caminho/25"
                    >
                        <ShieldCheck className="size-5 shrink-0" />
                        <span>
                            <strong>Moderação:</strong>{' '}
                            {plural(
                                moderation.pois,
                                'sítio proposto',
                                'sítios propostos',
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

                {next ? <NextRouteCard route={next} /> : <Welcome />}
                {next && <NextDays route={next} />}

                <div className="grid gap-8 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)] lg:items-start">
                    <section className="flex flex-col gap-3">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h2 className="font-display text-xl font-bold">
                                Novidades
                            </h2>
                            <nav
                                aria-label="De quem"
                                className="flex flex-wrap gap-1.5"
                            >
                                {sources.map(({ key, label }) => (
                                    <Link
                                        key={label}
                                        href={dashboard({
                                            query: {
                                                origem: key ?? undefined,
                                            },
                                        })}
                                        only={['feed', 'source']}
                                        preserveScroll
                                        preserveState
                                        aria-current={
                                            key === source ? 'true' : undefined
                                        }
                                        className={cn(
                                            'flex min-h-10 items-center rounded-full border px-3.5 text-sm font-semibold',
                                            key === source
                                                ? 'border-forest bg-forest text-white'
                                                : 'bg-card hover:border-forest',
                                        )}
                                    >
                                        {label}
                                    </Link>
                                ))}
                            </nav>
                        </div>
                        {entries.length === 0 ? (
                            <Empty>
                                {source === 'shared'
                                    ? 'Ninguém publicou ainda nas rotas partilhadas contigo.'
                                    : 'Ainda não há novidades. O que tu e os outros publicarem nas rotas aparece aqui.'}
                            </Empty>
                        ) : (
                            <>
                                {entries.map((entry) => (
                                    <FeedEntry
                                        key={entry.id}
                                        entry={entry}
                                        itinerary={entry.itinerary ?? undefined}
                                    />
                                ))}
                                <Link
                                    href={feed({
                                        query: { origem: source ?? undefined },
                                    })}
                                    className="self-start font-semibold text-forest underline dark:text-primary"
                                >
                                    Ver todas as novidades
                                </Link>
                            </>
                        )}
                    </section>

                    <section className="flex flex-col gap-3">
                        <div className="flex min-h-10 items-center justify-between gap-2">
                            <h2 className="font-display text-xl font-bold">
                                Os meus, há pouco
                            </h2>
                            <Link
                                href={library()}
                                className="font-semibold text-forest underline dark:text-primary"
                            >
                                Ver todos
                            </Link>
                        </div>
                        {recent.length === 0 ? (
                            <Empty>
                                Ainda não tens trilhos nem rotas.{' '}
                                <Link
                                    href={create()}
                                    className="font-semibold text-forest underline dark:text-primary"
                                >
                                    Cria o primeiro
                                </Link>
                                .
                            </Empty>
                        ) : (
                            <div className="divide-y overflow-hidden rounded-2xl border bg-card">
                                {recent.map((row) =>
                                    row.kind === 'track' ? (
                                        <ListRow
                                            key={`t${row.track.id}`}
                                            href={showTrack.url(row.track.id)}
                                            icon={
                                                <ActivityMark
                                                    type={
                                                        row.track.activity_type
                                                    }
                                                    className="size-9"
                                                />
                                            }
                                            title={row.track.name}
                                            detail={`Trilho · ${formatDistance(row.track.distance_m)} · ${row.track.visibility === 'public' ? 'público' : 'só eu vejo'}`}
                                        />
                                    ) : (
                                        <ListRow
                                            key={`i${row.itinerary.id}`}
                                            href={showItinerary.url(
                                                row.itinerary.slug,
                                            )}
                                            icon={
                                                <RowIcon color="#1e4634">
                                                    <RouteIcon />
                                                </RowIcon>
                                            }
                                            title={row.itinerary.name}
                                            detail={`Rota · ${plural(row.itinerary.stages_count, 'dia', 'dias')} · ${formatDistance(row.itinerary.distance_m)}`}
                                        />
                                    ),
                                )}
                            </div>
                        )}
                    </section>
                </div>
            </div>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [{ title: 'Início', href: dashboard() }],
};

/** A próxima rota, com um só passo em destaque: o que falta fazer agora. */
function NextRouteCard({ route }: { route: NextRoute }) {
    const { totals } = route;

    return (
        <section className="flex flex-col-reverse overflow-hidden rounded-2xl bg-forest text-white md:flex-row">
            <div className="flex flex-1 flex-col gap-4 p-5 md:p-7">
                <div>
                    <p className="font-semibold text-caminho">
                        {route.phase === 'before'
                            ? 'A tua próxima rota'
                            : route.phase === 'departure'
                              ? 'É hora de partir'
                              : 'A tua rota, a decorrer'}
                    </p>
                    <h1 className="mt-1 font-display text-3xl leading-tight font-bold">
                        {route.name}
                    </h1>
                </div>
                <dl className="flex flex-wrap gap-x-8 gap-y-3">
                    {route.starts_on && (
                        <Stat
                            label="partida"
                            value={stageDate(route.starts_on, 1)}
                        />
                    )}
                    <Stat
                        label={totals.stages === 1 ? 'dia' : 'dias'}
                        value={String(totals.stages)}
                    />
                    <Stat
                        label="distância"
                        value={formatDistance(totals.distance_m)}
                    />
                    <Stat
                        label="subida"
                        value={formatElevation(totals.elevation_gain_m)}
                    />
                </dl>
                {route.can_edit && route.without_bed > 0 && (
                    <p>
                        Falta escolher onde dormir em{' '}
                        {plural(route.without_bed, 'dia', 'dias')}.
                    </p>
                )}
                <div className="mt-auto flex flex-wrap gap-2 pt-1">
                    <NextStep route={route} />
                    <Button
                        asChild
                        className="h-11 bg-white text-[#17211b] hover:bg-white/85"
                    >
                        <Link href={showItinerary(route.slug)}>
                            Abrir a rota
                        </Link>
                    </Button>
                    {route.phase === 'started' && (
                        <Link
                            href={routeUrl(route.slug, 'pessoas', 'end')}
                            className="flex min-h-11 items-center px-2 underline"
                        >
                            Terminar a rota
                        </Link>
                    )}
                </div>
            </div>
            <div className="h-44 bg-secondary md:h-auto md:min-h-64 md:w-2/5">
                <LegsMap legs={route.legs} static className="h-full w-full" />
            </div>
        </section>
    );
}

/** O tempo dos próximos dias da rota, e os avisos do primeiro deles. */
function NextDays({ route }: { route: NextRoute }) {
    const days = useRouteWeather(
        route.starts_on || route.phase === 'started'
            ? routeWeather.url(route.slug)
            : null,
    )
        ?.filter((d) => d.summary !== null || d.alerts.length > 0)
        .slice(0, 3);

    if (!days || days.length === 0) {
        return null;
    }

    const [first] = days;

    return (
        <section className="flex flex-col gap-3">
            <h2 className="font-display text-xl font-bold">
                O tempo na tua rota
            </h2>
            {daysUntil(first.date) <= 2 && (
                <WeatherAlerts alerts={first.alerts} />
            )}
            <ul className="grid gap-2 sm:grid-cols-3">
                {days.map((day) => (
                    <li key={day.leg_id}>
                        <Link
                            href={showItinerary(route.slug, {
                                query: { dia: day.day },
                            })}
                            className="block h-full rounded-2xl border bg-card px-4 py-3 hover:border-forest"
                        >
                            <span className="block font-semibold">
                                Dia {day.day}, {longDate(day.date)}
                            </span>
                            <WeatherBadge weather={day} />
                        </Link>
                    </li>
                ))}
            </ul>
        </section>
    );
}

function NextStep({ route }: { route: NextRoute }) {
    const step =
        route.phase === 'departure'
            ? {
                  icon: Flag,
                  label: 'Começar a rota',
                  href: routeUrl(route.slug, 'pessoas', 'start'),
              }
            : route.phase === 'started'
              ? {
                    icon: MessageSquareText,
                    label: 'Publicar no feed',
                    href: routeUrl(route.slug, 'feed'),
                }
              : route.can_edit && route.without_bed > 0
                ? {
                      icon: BedDouble,
                      label: 'Escolher onde dormir',
                      href: routeUrl(route.slug, 'dormir'),
                  }
                : null;

    return (
        step && (
            <Button
                asChild
                className="h-11 bg-caminho text-[#17211b] hover:bg-caminho/85"
            >
                <Link href={step.href}>
                    <step.icon /> {step.label}
                </Link>
            </Button>
        )
    );
}

/** Ainda sem nenhuma rota por fazer. */
function Welcome() {
    return (
        <section className="flex flex-col gap-4 rounded-2xl bg-forest p-5 text-white md:p-7">
            <div>
                <h1 className="font-display text-3xl font-bold">
                    Para onde vamos a seguir?
                </h1>
                <p className="mt-1 max-w-[60ch]">
                    Procura um trilho ou um Caminho, ou começa a tua rota. A
                    próxima que tiveres por fazer aparece aqui.
                </p>
            </div>
            <div className="flex flex-wrap gap-2">
                <Button
                    asChild
                    className="h-11 bg-caminho text-[#17211b] hover:bg-caminho/85"
                >
                    <Link href={explore()}>
                        <Compass /> Explorar
                    </Link>
                </Button>
                <Button
                    asChild
                    className="h-11 bg-white text-[#17211b] hover:bg-white/85"
                >
                    <Link href={create()}>
                        <Plus /> Criar
                    </Link>
                </Button>
            </div>
        </section>
    );
}

function Stat({ label, value }: { label: string; value: string }) {
    return (
        <div className="flex flex-col-reverse">
            <dt className="text-sm text-white/80">{label}</dt>
            <dd className="font-display text-2xl leading-tight font-bold">
                {value}
            </dd>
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

function plural(n: number, one: string, many: string): string {
    return `${n} ${n === 1 ? one : many}`;
}
