import { Head, Link, router, usePage } from '@inertiajs/react';
import { Mountain, Upload } from 'lucide-react';
import { SealMark } from '@/components/seal-button';
import { TrackMap } from '@/components/track-map';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatDistance, formatElevation } from '@/lib/format';
import { create, index, show } from '@/routes/tracks';
import type { Paginated, SelectOption, Track } from '@/types';

type Props = {
    tracks: Paginated<Track>;
    activityTypes: SelectOption[];
    filters: { activity: string | null };
};

export default function TracksIndex({ tracks, activityTypes, filters }: Props) {
    const { auth } = usePage().props;

    const filterBy = (activity: string) =>
        router.get(
            index.url({ query: { activity: activity || undefined } }),
            {},
            { preserveScroll: true },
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

                    <ul className="flex min-h-0 flex-col gap-2 overflow-y-auto">
                        {tracks.data.map((track) => (
                            <li key={track.id}>
                                <Link
                                    href={show(track.id)}
                                    className="block rounded-lg border p-3 transition hover:bg-accent"
                                >
                                    <div className="flex items-start justify-between gap-2">
                                        <span className="font-medium">
                                            {track.name}
                                        </span>
                                        <Badge variant="secondary">
                                            {track.activity_label}
                                        </Badge>
                                    </div>
                                    <div className="mt-1 flex gap-3 text-sm text-muted-foreground">
                                        <span>
                                            {formatDistance(track.distance_m)}
                                        </span>
                                        <span className="flex items-center gap-1">
                                            <Mountain className="size-3.5" />
                                            {formatElevation(
                                                track.elevation_gain_m,
                                            )}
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
                                        {track.user && (
                                            <span>por {track.user.name}</span>
                                        )}
                                    </div>
                                </Link>
                            </li>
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
                                    <Link href={tracks.links.prev}>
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
                                    <Link href={tracks.links.next}>
                                        Seguintes
                                    </Link>
                                ) : (
                                    <span>Seguintes</span>
                                )}
                            </Button>
                        </div>
                    )}
                </section>

                <TrackMap
                    tracks={tracks.data}
                    onSelect={(track) => router.visit(show(track.id))}
                    className="h-[60svh] shrink-0 overflow-hidden rounded-xl border lg:h-auto lg:min-h-0 lg:flex-1"
                />
            </div>
        </>
    );
}

TracksIndex.layout = {
    breadcrumbs: [{ title: 'Trilhos', href: index() }],
};
