import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowUpRight, Check, Mountain, Route, Upload, X } from 'lucide-react';
import { SealMark } from '@/components/seal-button';
import { TrackMap } from '@/components/track-map';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatDistance, formatElevation } from '@/lib/format';
import { selectionColor, useTrackSelection } from '@/lib/track-selection';
import { cn } from '@/lib/utils';
import { create as createItinerary } from '@/routes/itineraries';
import { create, index, show } from '@/routes/tracks';
import type { Paginated, SelectOption, Track } from '@/types';

type Props = {
    tracks: Paginated<Track>;
    activityTypes: SelectOption[];
    filters: { activity: string | null };
};

export default function TracksIndex({ tracks, activityTypes, filters }: Props) {
    const { auth } = usePage().props;
    const {
        tracks: selected,
        toggle,
        clear,
    } = useTrackSelection(auth.user?.id ?? null);

    const filterBy = (activity: string) =>
        router.get(
            index.url({ query: { activity: activity || undefined } }),
            {},
            { preserveScroll: true, preserveState: true },
        );

    return (
        <>
            <Head title="Explorar trilhos" />

            <div className="flex flex-1 flex-col gap-4 p-4 lg:h-[calc(100svh-5rem)] lg:flex-none lg:flex-row">
                <section className="flex flex-col gap-3 lg:min-h-0 lg:w-96 lg:shrink-0">
                    <div className="flex items-center justify-between gap-2">
                        <h1 className="text-xl font-semibold">Trilhos</h1>
                        {auth.user && (
                            <Button asChild size="sm">
                                <Link href={create()}>
                                    <Upload /> Carregar
                                </Link>
                            </Button>
                        )}
                    </div>

                    <select
                        aria-label="Filtrar por atividade"
                        className="h-9 shrink-0 rounded-md border bg-transparent px-3 text-sm"
                        value={filters.activity ?? ''}
                        onChange={(e) => filterBy(e.target.value)}
                    >
                        <option value="">Todas as atividades</option>
                        {activityTypes.map((type) => (
                            <option key={type.value} value={type.value}>
                                {type.label}
                            </option>
                        ))}
                    </select>

                    {tracks.data.length === 0 && (
                        <p className="rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground">
                            Ainda não há trilhos.{' '}
                            {auth.user
                                ? 'Carrega o primeiro GPX ou FIT.'
                                : 'Entra para carregar o primeiro.'}
                        </p>
                    )}

                    <ul
                        // Página ou filtro novos: a lista volta ao topo.
                        key={`${filters.activity}-${tracks.meta.current_page}`}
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
                        className="h-full overflow-hidden rounded-xl border"
                    />
                    {selected.length === 0 && (
                        <p className="pointer-events-none absolute inset-x-0 top-4 mx-auto w-fit max-w-[70%] rounded-full bg-card px-4 py-2 text-center text-sm shadow-md">
                            Escolhe trilhos na lista para os veres aqui
                        </p>
                    )}
                </div>
            </div>
        </>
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
                {isSelected ? (
                    <SelectionNumber index={position} />
                ) : (
                    <span className="mt-0.5 size-5 shrink-0 rounded-full border" />
                )}
                <span className="min-w-0 flex-1">
                    <span className="flex items-start justify-between gap-2">
                        <span className="font-medium">{track.name}</span>
                        <Badge variant="secondary">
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
        <div className="sticky bottom-2 z-10 shrink-0 space-y-2 rounded-xl border bg-card p-3 shadow-lg lg:static lg:shadow-none">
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

function SelectionNumber({ index }: { index: number }) {
    const color = selectionColor(index);

    return (
        <span
            className="mt-0.5 flex h-5 min-w-5 shrink-0 items-center justify-center rounded-full px-1 text-xs font-semibold"
            style={{
                backgroundColor: color,
                color: color === '#f2b705' ? '#17211b' : '#ffffff',
            }}
        >
            {index + 1}
        </span>
    );
}

TracksIndex.layout = {
    breadcrumbs: [{ title: 'Trilhos', href: index() }],
};
