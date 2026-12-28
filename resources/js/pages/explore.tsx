import { Head, Link, router } from '@inertiajs/react';
import {
    BedDouble,
    Camera,
    Footprints,
    MapPin,
    Route as RouteIcon,
    Utensils,
    X,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { ActivityMark } from '@/components/activity-mark';
import { ExploreTabs } from '@/components/explore-tabs';
import { ListRow, RowIcon } from '@/components/list-row';
import { SearchBox } from '@/components/search-box';
import { TrackMap } from '@/components/track-map';
import { formatDistance, formatElevation } from '@/lib/format';
import { groupOf } from '@/lib/pois';
import { explore } from '@/routes';
import { index as caminhosIndex, show as showCaminho } from '@/routes/caminhos';
import {
    index as itinerariesIndex,
    show as showRoute,
} from '@/routes/itineraries';
import { index as placesIndex, show as showPlace } from '@/routes/pois';
import { index as tracksIndex, show as showTrack } from '@/routes/tracks';
import type {
    CaminhoSummary,
    ItineraryListItem,
    PoiGroup,
    Track,
    TrackStart,
} from '@/types';

type Found<T> = { total: number; data: T[] };

type FoundTrack = Pick<
    Track,
    | 'id'
    | 'name'
    | 'activity_type'
    | 'activity_label'
    | 'distance_m'
    | 'elevation_gain_m'
>;

type FoundPlace = {
    id: number;
    name: string;
    category: string;
    group: PoiGroup;
    stamps: boolean;
};

/** Um Caminho no mapa vem com o endereço dele e o id negativo. */
type Start = TrackStart & { slug?: string };

type Props = {
    q: string | null;
    caminhos: Found<CaminhoSummary>;
    itineraries: Found<ItineraryListItem>;
    tracks: Found<FoundTrack>;
    /** Só com uma pesquisa: são muitos milhares. */
    places: Found<FoundPlace> | null;
    starts: Start[];
};

const NO_TRACKS: Track[] = [];

const placeIcons: Record<PoiGroup, LucideIcon> = {
    dormir: BedDouble,
    comer: Utensils,
    ver: Camera,
    servicos: MapPin,
};

/** Explorar tudo de uma vez: Caminhos, rotas, trilhos e sítios. */
export default function Explore({
    q,
    caminhos,
    itineraries,
    tracks,
    places,
    starts,
}: Props) {
    const [group, setGroup] = useState<number[]>([]);
    const here = starts.filter((s) => group.includes(s.id));
    const query = { query: { q: q || undefined } };
    const nothing =
        caminhos.total +
            itineraries.total +
            tracks.total +
            (places?.total ?? 0) ===
        0;
    const hrefOf = (start: Start) =>
        start.slug ? showCaminho.url(start.slug) : showTrack.url(start.id);

    return (
        <>
            <Head title="Explorar" />

            <div className="flex flex-1 flex-col gap-4 p-4 lg:h-[calc(100svh-5rem)] lg:flex-none lg:flex-row">
                <section className="flex flex-col gap-3 lg:min-h-0 lg:w-96 lg:shrink-0">
                    <h1 className="font-display text-3xl font-bold">
                        Explorar
                    </h1>
                    <SearchBox
                        key={q}
                        label="Procurar em tudo"
                        placeholder="Trilho, rota, Caminho ou sítio"
                        value={q}
                        onSearch={(text) =>
                            router.get(
                                explore.url({
                                    query: { q: text || undefined },
                                }),
                                {},
                                { preserveState: true },
                            )
                        }
                    />
                    <ExploreTabs active="tudo" q={q} />

                    <div className="flex min-h-0 flex-col gap-5 lg:overflow-y-auto lg:pr-1">
                        {nothing && (
                            <p className="rounded-xl border border-dashed bg-card p-6 text-center text-muted-foreground">
                                {q
                                    ? `Nada com "${q}" no nome. Experimenta uma palavra mais curta, ou procura pelo mapa.`
                                    : 'Ainda não há nada para explorar.'}
                            </p>
                        )}

                        <Results
                            title="Caminhos e Grandes Rotas"
                            found={caminhos}
                            more={caminhosIndex.url()}
                        >
                            {caminhos.data.map((c) => (
                                <ListRow
                                    key={c.slug}
                                    href={showCaminho.url(c.slug)}
                                    icon={
                                        <RowIcon color="#f2b705" ink="#17211b">
                                            <Footprints />
                                        </RowIcon>
                                    }
                                    title={c.name}
                                    detail={[
                                        `Desde ${c.starts_at}`,
                                        c.modes[0] &&
                                            `${days(c.modes[0].stages)} ${c.modes[0].label.toLowerCase()}`,
                                        c.modes[0] &&
                                            formatDistance(
                                                c.modes[0].distance_m,
                                            ),
                                    ]
                                        .filter(Boolean)
                                        .join(' · ')}
                                />
                            ))}
                        </Results>

                        <Results
                            title="Rotas"
                            found={itineraries}
                            more={itinerariesIndex.url(query)}
                        >
                            {itineraries.data.map((i) => (
                                <ListRow
                                    key={i.id}
                                    href={showRoute.url(i.slug)}
                                    icon={
                                        <RowIcon color="#1e4634">
                                            <RouteIcon />
                                        </RowIcon>
                                    }
                                    title={i.name}
                                    detail={[
                                        `Rota de ${days(i.stages_count)}`,
                                        formatDistance(i.distance_m),
                                        i.user && `por ${i.user.name}`,
                                    ]
                                        .filter(Boolean)
                                        .join(' · ')}
                                />
                            ))}
                        </Results>

                        <Results
                            title="Trilhos"
                            found={tracks}
                            more={tracksIndex.url(query)}
                        >
                            {tracks.data.map((t) => (
                                <ListRow
                                    key={t.id}
                                    href={showTrack.url(t.id)}
                                    icon={
                                        <ActivityMark
                                            type={t.activity_type}
                                            className="size-9"
                                        />
                                    }
                                    title={t.name}
                                    detail={`${t.activity_label} · ${formatDistance(t.distance_m)} · ↑ ${formatElevation(t.elevation_gain_m)}`}
                                />
                            ))}
                        </Results>

                        {places && (
                            <Results title="Sítios" found={places} more={null}>
                                {places.data.map((p) => {
                                    const Icon = placeIcons[p.group];

                                    return (
                                        <ListRow
                                            key={p.id}
                                            href={showPlace.url(p.id)}
                                            icon={
                                                <RowIcon
                                                    color={
                                                        groupOf(p.group).color
                                                    }
                                                >
                                                    <Icon />
                                                </RowIcon>
                                            }
                                            title={p.name}
                                            detail={
                                                p.stamps
                                                    ? `${p.category} · carimba a credencial`
                                                    : p.category
                                            }
                                        />
                                    );
                                })}
                            </Results>
                        )}

                        <Link
                            href={placesIndex()}
                            className="mb-2 flex items-center gap-2 font-semibold text-forest underline dark:text-primary"
                        >
                            <MapPin className="size-4" /> Procurar onde dormir,
                            comer e o que ver no mapa
                        </Link>
                    </div>
                </section>

                <div className="relative order-first h-[36svh] shrink-0 lg:order-none lg:h-auto lg:min-h-0 lg:flex-1">
                    <TrackMap
                        tracks={NO_TRACKS}
                        starts={starts}
                        startsKey={q ?? ''}
                        onPickStart={(id) => {
                            const start = starts.find((s) => s.id === id);

                            if (start) {
                                router.visit(hrefOf(start));
                            }
                        }}
                        onPickGroup={setGroup}
                        className="h-full overflow-hidden rounded-xl border"
                    />
                    {here.length > 0 && (
                        <div className="absolute top-3 left-3 flex max-h-[calc(100%-1.5rem)] w-80 max-w-[calc(100%-4.5rem)] flex-col rounded-xl border bg-card shadow-lg">
                            <div className="flex items-center justify-between pl-3">
                                <span className="text-sm font-medium">
                                    {here.length} começam aqui
                                </span>
                                <button
                                    type="button"
                                    aria-label="Fechar"
                                    onClick={() => setGroup([])}
                                    className="flex size-10 items-center justify-center text-muted-foreground"
                                >
                                    <X className="size-4" />
                                </button>
                            </div>
                            <div className="min-h-0 divide-y overflow-y-auto border-t">
                                {here.map((start) => (
                                    <ListRow
                                        key={start.id}
                                        href={hrefOf(start)}
                                        icon={
                                            <ActivityMark
                                                type={start.activity_type}
                                                className="size-8"
                                            />
                                        }
                                        title={start.name}
                                        detail={
                                            start.slug
                                                ? start.activity_type ===
                                                  'pilgrimage'
                                                    ? 'Caminho de Santiago'
                                                    : 'Grande Rota'
                                                : formatDistance(
                                                      start.distance_m,
                                                  )
                                        }
                                    />
                                ))}
                            </div>
                        </div>
                    )}
                </div>
            </div>
        </>
    );
}

Explore.layout = { breadcrumbs: [{ title: 'Explorar', href: explore() }] };

function days(n: number): string {
    return `${n} ${n === 1 ? 'dia' : 'dias'}`;
}

function Results({
    title,
    found,
    more,
    children,
}: {
    title: string;
    found: Found<unknown>;
    /** Onde está a lista toda. */
    more: string | null;
    children: ReactNode;
}) {
    if (found.total === 0) {
        return null;
    }

    return (
        <section>
            <div className="mb-1.5 flex items-baseline justify-between gap-2">
                <h2 className="font-display text-lg font-bold">{title}</h2>
                {found.total > found.data.length &&
                    (more ? (
                        <Link
                            href={more}
                            className="text-sm font-semibold text-forest underline dark:text-primary"
                        >
                            Ver todos ({found.total})
                        </Link>
                    ) : (
                        <span className="text-sm text-muted-foreground">
                            {found.data.length} de {found.total}
                        </span>
                    ))}
            </div>
            <div className="divide-y overflow-hidden rounded-xl border bg-card">
                {children}
            </div>
        </section>
    );
}
