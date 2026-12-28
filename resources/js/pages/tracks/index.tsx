import { Head, Link, router, usePage } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { ArrowUpRight, Check, Mountain, Route, X } from 'lucide-react';
import { ActivityMark } from '@/components/activity-mark';
import { SealMark } from '@/components/seal-button';
import { NO_FILTERS, TrackFiltersForm } from '@/components/track-filters';
import { ExploreTabs } from '@/components/explore-tabs';
import { TrackMap } from '@/components/track-map';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatDistance, formatElevation } from '@/lib/format';
import {
    selectionColor,
    selectionTextColor,
    useTrackSelection,
} from '@/lib/track-selection';
import { cn } from '@/lib/utils';
import { create as createItinerary } from '@/routes/itineraries';
import { explore } from '@/routes';
import { index, show, summary } from '@/routes/tracks';
import type {
    Paginated,
    SelectOption,
    Track,
    TrackFilters,
    TrackStart,
} from '@/types';

type Props = {
    tracks: Paginated<Track>;
    activityTypes: SelectOption[];
    /** Onde começam todos os trilhos dos filtros, não só os desta página. */
    starts: TrackStart[];
    filters: TrackFilters;
};

export default function TracksIndex({
    tracks,
    starts,
    activityTypes,
    filters,
}: Props) {
    const { auth } = usePage().props;
    const {
        tracks: selected,
        toggle,
        clear,
    } = useTrackSelection(auth.user?.id ?? null);

    const filtersKey = JSON.stringify(filters);
    const isFiltered = filtersKey !== JSON.stringify(NO_FILTERS);
    const applyFilters = (changes: Partial<TrackFilters>) => {
        const next = { ...filters, ...changes };
        setGroup([]);
        router.get(
            index.url({
                query: {
                    q: next.q ?? undefined,
                    activity: next.activity ?? undefined,
                    distance: next.distance ?? undefined,
                    climb: next.climb ?? undefined,
                    near: next.near ?? undefined,
                    place: next.place ?? undefined,
                    mine: next.mine ? 1 : undefined,
                    caminhos: next.caminhos ? undefined : 0,
                },
            }),
            {},
            { preserveScroll: true, preserveState: true },
        );
    };

    // Quem vem de Criar > Juntar trilhos numa rota: explica-se o que fazer.
    const { url } = usePage();
    const [joining] = useState(() => url.includes('juntar='));

    // Trilhos que começam no sítio em que se carregou no mapa.
    const [group, setGroup] = useState<number[]>([]);
    const groupStarts = starts.filter((s) => group.includes(s.id));
    const [failed, setFailed] = useState(false);
    const loading = useRef(new Set<number>());

    // No mapa estão trilhos de todas as páginas: os que não estão nesta são pedidos.
    const pick = async (id: number) => {
        const known = [...selected, ...tracks.data].find((t) => t.id === id);

        if (known) {
            toggle(known);

            return;
        }

        if (loading.current.has(id)) {
            return;
        }

        loading.current.add(id);
        setFailed(false);

        try {
            const response = await fetch(summary.url(id), {
                headers: { Accept: 'application/json' },
            });

            if (!response.ok) {
                throw new Error(`Trilho ${id}: ${response.status}`);
            }

            toggle((await response.json()) as Track);
        } catch {
            setFailed(true);
        } finally {
            loading.current.delete(id);
        }
    };

    return (
        <>
            <Head title="Explorar trilhos" />

            <div className="flex flex-1 flex-col gap-4 p-4 lg:h-[calc(100svh-5rem)] lg:flex-none lg:flex-row">
                <section className="flex flex-col gap-3 lg:min-h-0 lg:w-96 lg:shrink-0">
                    <h1 className="font-display text-3xl font-bold">
                        Explorar
                    </h1>
                    <ExploreTabs active="trilhos" q={filters.q} />
                    {joining && (
                        <p className="rounded-xl bg-caminho/20 p-3">
                            {auth.user
                                ? 'Escolhe os trilhos pela ordem dos dias e carrega em "Criar rota". Podes juntar os teus e os públicos.'
                                : 'Escolhe os trilhos pela ordem dos dias. Para guardar a rota precisas de entrar.'}
                        </p>
                    )}
                    <div className="flex items-center justify-between gap-2">
                        <h2 className="text-lg font-semibold">
                            Trilhos{' '}
                            <span className="text-base font-normal text-muted-foreground">
                                {tracks.meta.total}
                            </span>
                        </h2>
                        {isFiltered && (
                            <button
                                type="button"
                                onClick={() => applyFilters(NO_FILTERS)}
                                className="mr-auto cursor-pointer text-sm text-muted-foreground underline underline-offset-4"
                            >
                                Limpar filtros
                            </button>
                        )}
                    </div>

                    <TrackFiltersForm
                        filters={filters}
                        activityTypes={activityTypes}
                        canFilterMine={auth.user !== null}
                        onChange={applyFilters}
                    />

                    {selected.length === 0 && tracks.data.length > 0 && (
                        <p className="text-sm text-muted-foreground">
                            Carrega num trilho da lista ou num ícone do mapa
                            para ver o percurso.
                        </p>
                    )}

                    {tracks.data.length === 0 && (
                        <p className="rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground">
                            {isFiltered
                                ? 'Nenhum trilho com estes filtros.'
                                : auth.user
                                  ? 'Ainda não há trilhos. Carrega o primeiro GPX ou FIT.'
                                  : 'Ainda não há trilhos. Entra para carregar o primeiro.'}
                        </p>
                    )}

                    <ul
                        // Página ou filtro novos: a lista volta ao topo.
                        key={`${filtersKey}-${tracks.meta.current_page}`}
                        className="flex min-h-0 flex-col gap-2 overflow-y-auto"
                    >
                        {tracks.data.map((track) => (
                            <TrackRow
                                key={track.id}
                                track={track}
                                position={selected.findIndex(
                                    (t) => t.id === track.id,
                                )}
                                onToggle={() => toggle(track)}
                            />
                        ))}
                    </ul>

                    {(tracks.links.prev || tracks.links.next) && (
                        <div className="flex justify-between">
                            <Button
                                variant="outline"
                                size="sm"
                                disabled={!tracks.links.prev}
                                asChild={!!tracks.links.prev}
                            >
                                {tracks.links.prev ? (
                                    <Link
                                        href={tracks.links.prev}
                                        preserveState
                                        only={['tracks']}
                                    >
                                        Anteriores
                                    </Link>
                                ) : (
                                    <span>Anteriores</span>
                                )}
                            </Button>
                            <Button
                                variant="outline"
                                size="sm"
                                disabled={!tracks.links.next}
                                asChild={!!tracks.links.next}
                            >
                                {tracks.links.next ? (
                                    <Link
                                        href={tracks.links.next}
                                        preserveState
                                        only={['tracks']}
                                    >
                                        Seguintes
                                    </Link>
                                ) : (
                                    <span>Seguintes</span>
                                )}
                            </Button>
                        </div>
                    )}

                    {selected.length > 0 && (
                        <SelectionPanel
                            tracks={selected}
                            onRemove={toggle}
                            onClear={clear}
                        />
                    )}
                </section>

                {/* No telemóvel o mapa fica preso no topo, para se ver o trilho a aparecer. */}
                <div className="sticky top-0 z-10 order-first h-[36svh] shrink-0 rounded-xl bg-background lg:relative lg:top-0 lg:order-none lg:h-auto lg:min-h-0 lg:flex-1">
                    <TrackMap
                        tracks={selected}
                        colorOf={selectionColor}
                        onSelect={(track) => router.visit(show(track.id))}
                        starts={starts}
                        startsKey={filtersKey}
                        onPickStart={(id) => {
                            setGroup([]);
                            void pick(id);
                        }}
                        onPickGroup={setGroup}
                        className="h-full overflow-hidden rounded-xl border"
                    />
                    {groupStarts.length > 0 && (
                        <StartGroup
                            starts={groupStarts}
                            selectedIds={selected.map((t) => t.id)}
                            onToggle={(id) => void pick(id)}
                            onClose={() => setGroup([])}
                        />
                    )}
                    {failed && (
                        <p
                            role="alert"
                            className="pointer-events-none absolute inset-x-0 bottom-10 mx-auto w-fit max-w-[80%] rounded-xl bg-card px-4 py-2 text-center text-sm shadow-md"
                        >
                            Não foi possível abrir esse trilho. Tenta outra vez.
                        </p>
                    )}
                </div>
            </div>
        </>
    );
}

/** Vários trilhos começam no mesmo sítio (ex.: a etapa a pé e a de bicicleta): qual deles? */
function StartGroup({
    starts,
    selectedIds,
    onToggle,
    onClose,
}: {
    starts: TrackStart[];
    selectedIds: number[];
    onToggle: (id: number) => void;
    onClose: () => void;
}) {
    return (
        <div className="absolute top-3 left-3 flex max-h-[calc(100%-1.5rem)] w-72 max-w-[calc(100%-4.5rem)] flex-col rounded-xl border bg-card p-2 text-sm shadow-lg">
            <div className="flex items-center justify-between gap-2 px-1 pb-1">
                <span className="font-medium">
                    {starts.length === 1
                        ? '1 trilho começa aqui'
                        : `${starts.length} trilhos começam aqui`}
                </span>
                <button
                    type="button"
                    aria-label="Fechar"
                    onClick={onClose}
                    className="cursor-pointer p-1 text-muted-foreground hover:text-foreground"
                >
                    <X className="size-4" />
                </button>
            </div>
            <ul className="min-h-0 overflow-y-auto">
                {starts.map((start) => {
                    const position = selectedIds.indexOf(start.id);

                    return (
                        <li key={start.id}>
                            <button
                                type="button"
                                aria-pressed={position >= 0}
                                onClick={() => onToggle(start.id)}
                                className="flex w-full cursor-pointer gap-2 rounded-lg p-1.5 text-left hover:bg-accent"
                            >
                                <SelectionMark position={position} />
                                <ActivityMark
                                    type={start.activity_type}
                                    className="mt-0.5"
                                />
                                <span className="min-w-0">
                                    {start.name}{' '}
                                    <span className="text-muted-foreground">
                                        {formatDistance(start.distance_m)}
                                    </span>
                                </span>
                            </button>
                        </li>
                    );
                })}
            </ul>
        </div>
    );
}

/** Carregar no trilho mostra-o no mapa; a seta abre a página dele. */
function TrackRow({
    track,
    position,
    onToggle,
}: {
    track: Track;
    /** Lugar na seleção, ou -1. */
    position: number;
    onToggle: () => void;
}) {
    const isSelected = position >= 0;

    return (
        <li
            className={cn(
                'flex rounded-lg border transition',
                isSelected ? 'border-forest bg-accent' : 'hover:bg-accent',
            )}
        >
            <button
                type="button"
                aria-pressed={isSelected}
                onClick={onToggle}
                className="flex min-w-0 flex-1 cursor-pointer gap-3 rounded-lg p-3 text-left"
            >
                <SelectionMark position={position} />
                <span className="min-w-0 flex-1">
                    <span className="flex items-start justify-between gap-2">
                        <span className="font-medium">{track.name}</span>
                        <Badge variant="secondary" className="gap-1.5 pl-1">
                            <ActivityMark type={track.activity_type} />
                            {track.activity_label}
                        </Badge>
                    </span>
                    <span className="mt-1 flex flex-wrap gap-x-3 text-sm text-muted-foreground">
                        <span>{formatDistance(track.distance_m)}</span>
                        <span className="flex items-center gap-1">
                            <Mountain className="size-3.5" />
                            {formatElevation(track.elevation_gain_m)}
                        </span>
                        {!!track.seals_count && (
                            <span
                                className="flex items-center gap-1 text-variant"
                                title="Carimbos"
                            >
                                <SealMark className="size-3.5" />
                                {track.seals_count}
                            </span>
                        )}
                        {track.user && <span>por {track.user.name}</span>}
                    </span>
                </span>
            </button>
            <Link
                href={show(track.id)}
                aria-label={`Abrir ${track.name}`}
                title="Abrir trilho"
                className="flex w-10 shrink-0 items-center justify-center rounded-r-lg border-l text-muted-foreground hover:text-foreground"
            >
                <ArrowUpRight className="size-4" />
            </Link>
        </li>
    );
}

/** Os escolhidos, também os de outras páginas da lista, e o que fazer com eles. */
function SelectionPanel({
    tracks,
    onRemove,
    onClear,
}: {
    tracks: Track[];
    onRemove: (track: Track) => void;
    onClear: () => void;
}) {
    const total = tracks.reduce((sum, t) => sum + t.distance_m, 0);

    return (
        <div className="sticky bottom-20 z-10 shrink-0 space-y-2 rounded-xl border bg-card p-3 shadow-lg md:bottom-2 lg:static lg:shadow-none">
            <div className="flex items-center justify-between gap-2 text-sm">
                <span className="flex items-center gap-1.5 font-medium">
                    <Check className="size-4" />
                    {tracks.length === 1
                        ? '1 trilho escolhido'
                        : `${tracks.length} trilhos escolhidos`}
                    {' · '}
                    {formatDistance(total)}
                </span>
                <button
                    type="button"
                    onClick={onClear}
                    className="cursor-pointer text-muted-foreground underline-offset-4 hover:underline"
                >
                    Limpar
                </button>
            </div>

            <ol className="max-h-24 space-y-1 overflow-y-auto text-sm lg:max-h-40">
                {tracks.map((track, i) => (
                    <li key={track.id} className="flex items-start gap-2">
                        <SelectionNumber index={i} />
                        <span className="line-clamp-2 min-w-0 flex-1">
                            {track.name}
                        </span>
                        <button
                            type="button"
                            aria-label={`Tirar ${track.name}`}
                            onClick={() => onRemove(track)}
                            className="cursor-pointer p-0.5 text-muted-foreground hover:text-foreground"
                        >
                            <X className="size-4" />
                        </button>
                    </li>
                ))}
            </ol>

            <Button asChild className="w-full">
                <Link
                    href={createItinerary({
                        query: { trilhos: tracks.map((t) => t.id).join(',') },
                    })}
                >
                    <Route /> Criar rota com{' '}
                    {tracks.length === 1 ? 'este trilho' : 'estes trilhos'}
                </Link>
            </Button>
        </div>
    );
}

/** O número da escolha, ou um círculo vazio (-1). */
function SelectionMark({ position }: { position: number }) {
    return position >= 0 ? (
        <SelectionNumber index={position} />
    ) : (
        <span className="mt-0.5 size-5 shrink-0 rounded-full border" />
    );
}

function SelectionNumber({ index }: { index: number }) {
    return (
        <span
            className="mt-0.5 flex h-5 min-w-5 shrink-0 items-center justify-center rounded-full px-1 text-xs font-semibold"
            style={{
                backgroundColor: selectionColor(index),
                color: selectionTextColor(index),
            }}
        >
            {index + 1}
        </span>
    );
}

TracksIndex.layout = {
    breadcrumbs: [
        { title: 'Explorar', href: explore() },
        { title: 'Trilhos', href: index() },
    ],
};
