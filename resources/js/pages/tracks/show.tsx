import { Form, Head, Link, router, usePage } from '@inertiajs/react';
import { Download, Eye, EyeOff, Scissors, Trash2 } from 'lucide-react';
import SealController from '@/actions/App/Http/Controllers/SealController';
import TrackController from '@/actions/App/Http/Controllers/TrackController';
import { useMemo } from 'react';
import { PlacesPanel, placeDistance } from '@/components/places-panel';
import { ResizableMapFrame } from '@/components/resizable-map-frame';
import { SendToDevice } from '@/components/send-to-device';
import { SealButton } from '@/components/seal-button';
import { ElevationProfile } from '@/components/elevation-profile';
import { TrackMap } from '@/components/track-map';
import { TrackStats } from '@/components/track-stats';
import { TrackWeather } from '@/components/weather/track-weather';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { usePlaceFinder } from '@/hooks/use-place-finder';
import type { ListedPlace } from '@/hooks/use-place-finder';
import { formatDistance } from '@/lib/format';
import { legColors } from '@/lib/itinerary';
import { stopKinds } from '@/lib/stops';
import { explore, login } from '@/routes';
import { show as showPoi } from '@/routes/pois';
import { course, download, gpx, index, show, split } from '@/routes/tracks';
import {
    destroy as removePlace,
    nearby as nearbyPlaces,
    search as searchPlaces,
    store as storePlace,
} from '@/routes/tracks/places';
import type { SealSummary, Track, TrackPlace } from '@/types';

type Segment = {
    position: number;
    kind: 'drawn' | 'reused';
    distance_m: number;
    source: { id: number; name: string; author: string } | null;
};

type Props = {
    track: Track;
    /** Só os que a própria pessoa juntou. */
    places: TrackPlace[];
    canUpdate: boolean;
    canDelete: boolean;
    segments: Segment[];
    seals: SealSummary;
    canSeal: boolean;
    canSplit: boolean;
};

export default function TrackShow({
    track,
    places,
    canUpdate,
    canDelete,
    segments,
    seals,
    canSeal,
    canSplit,
}: Props) {
    const { auth } = usePage().props;
    const listed = useMemo(
        () =>
            places.map((place): ListedPlace => {
                const kind = stopKinds.find((k) => k.kind === place.kind)!;

                return {
                    key: `t${place.id}`,
                    name: place.name,
                    detail: [
                        place.poi?.category ?? kind.title,
                        placeDistance(place.at_m, place.away_m),
                    ].join(' · '),
                    color: kind.color,
                    lat: place.lat,
                    lon: place.lon,
                    poiId: place.poi?.id ?? null,
                    href: place.poi ? showPoi.url(place.poi.id) : undefined,
                    remove: () =>
                        router.delete(removePlace.url([track.id, place.id]), {
                            only: ['places'],
                            preserveScroll: true,
                            preserveState: true,
                        }),
                };
            }),
        [places, track.id],
    );
    const finder = usePlaceFinder(listed, {
        key: track.id,
        nearbyUrl: nearbyPlaces.url(track.id),
        searchUrl: searchPlaces.url(track.id),
    });
    const [west, south, east, north] = track.bbox ?? [-8.6, 41, -8.6, 41];
    const mapTracks = useMemo(() => [track], [track]);

    return (
        <>
            <Head title={track.name} />

            <div className="flex flex-col gap-4 p-4">
                <header className="flex flex-wrap items-start justify-between gap-3">
                    <div className="space-y-1">
                        <h1 className="text-2xl font-semibold">{track.name}</h1>
                        <div className="flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
                            <Badge variant="secondary">
                                {track.activity_label}
                            </Badge>
                            {track.visibility === 'private' && (
                                <Badge variant="outline">Privado</Badge>
                            )}
                            {track.user && <span>por {track.user.name}</span>}
                            {track.started_at && (
                                <span>
                                    {new Date(
                                        track.started_at,
                                    ).toLocaleDateString('pt-PT')}
                                </span>
                            )}
                        </div>
                    </div>

                    <div className="flex flex-wrap gap-2">
                        <SendToDevice
                            courses={[
                                {
                                    key: track.id,
                                    label: track.name,
                                    places: places.length,
                                    url: (format) =>
                                        course.url([track.id, format]),
                                },
                            ]}
                            isPublic={track.visibility === 'public'}
                            addPlaces={
                                auth.user
                                    ? {
                                          onClick: () =>
                                              finder.setMode('search'),
                                          text: 'Juntar sítios onde comer, dormir ou parar',
                                      }
                                    : undefined
                            }
                        />
                        <Button variant="outline" asChild>
                            <a href={gpx.url(track.id)}>
                                <Download /> GPX
                            </a>
                        </Button>
                        {track.source_format !== 'gpx' && (
                            <Button variant="outline" asChild>
                                <a href={download.url(track.id)}>
                                    <Download /> Original (
                                    {track.source_format.toUpperCase()})
                                </a>
                            </Button>
                        )}
                        {canSplit && (
                            <Button variant="outline" asChild>
                                <Link href={split(track.id)}>
                                    <Scissors /> Dividir em etapas
                                </Link>
                            </Button>
                        )}
                        {canUpdate && (
                            <Form
                                {...TrackController.update.form(track.id)}
                                options={{ preserveScroll: true }}
                                onBefore={() =>
                                    track.visibility === 'public' ||
                                    confirm(
                                        'Tornar este trilho público? Toda a gente vê o percurso completo, incluindo onde começa e acaba.',
                                    )
                                }
                            >
                                {({ processing }) => (
                                    <>
                                        <input
                                            type="hidden"
                                            name="visibility"
                                            value={
                                                track.visibility === 'public'
                                                    ? 'private'
                                                    : 'public'
                                            }
                                        />
                                        <Button
                                            variant="outline"
                                            disabled={processing}
                                        >
                                            {track.visibility === 'public' ? (
                                                <>
                                                    <EyeOff /> Tornar privado
                                                </>
                                            ) : (
                                                <>
                                                    <Eye /> Tornar público
                                                </>
                                            )}
                                        </Button>
                                    </>
                                )}
                            </Form>
                        )}
                        {canDelete && (
                            <Form
                                {...TrackController.destroy.form(track.id)}
                                onBefore={() => confirm('Apagar este trilho?')}
                            >
                                {({ processing }) => (
                                    <Button
                                        variant="destructive"
                                        disabled={processing}
                                    >
                                        <Trash2 /> Apagar
                                    </Button>
                                )}
                            </Form>
                        )}
                    </div>
                </header>

                <SealButton
                    size="lg"
                    seals={seals}
                    canSeal={canSeal}
                    url={SealController.track.url(track.id)}
                    seed={track.id}
                    reason={
                        auth.user
                            ? undefined
                            : 'Entra para carimbar este trilho.'
                    }
                />

                <TrackStats track={track} />

                <div className="flex flex-col gap-4 lg:flex-row lg:items-start">
                    <ResizableMapFrame
                        storageKey="track"
                        defaultHeight="55vh"
                        className="lg:min-w-0 lg:flex-1"
                    >
                        <TrackMap
                            tracks={mapTracks}
                            places={finder.layer}
                            className="h-full overflow-hidden rounded-xl border"
                        />
                    </ResizableMapFrame>
                    {auth.user ? (
                        <PlacesPanel
                            className="lg:w-96 lg:shrink-0"
                            listed={listed}
                            finder={finder}
                            near={{
                                lat: (south + north) / 2,
                                lon: (west + east) / 2,
                            }}
                            where="deste trilho"
                            empty="Junta cafés, fontes, miradouros ou sítios teus. Vão contigo no ficheiro para o aparelho."
                            note="Só tu vês esta lista. Vai no ficheiro para o aparelho e nas rotas que criares com este trilho."
                            onAdd={(place, onDone) =>
                                router.post(storePlace.url(track.id), place, {
                                    only: ['places', 'errors'],
                                    preserveScroll: true,
                                    preserveState: true,
                                    onError: (errors) =>
                                        onDone(Object.values(errors)[0]),
                                    onSuccess: () => onDone(null),
                                })
                            }
                        />
                    ) : (
                        <p className="rounded-2xl border bg-card p-4 text-sm lg:w-96 lg:shrink-0">
                            <Link
                                href={login()}
                                className="font-semibold text-forest hover:underline"
                            >
                                Entra
                            </Link>{' '}
                            para juntar sítios a este trilho.
                        </p>
                    )}
                </div>

                {track.geometry && (
                    <section className="rounded-xl border p-4">
                        <h2 className="mb-2 text-sm font-medium">Altimetria</h2>
                        <ElevationProfile geometry={track.geometry} />
                    </section>
                )}

                <TrackWeather trackId={track.id} />

                {segments.length > 0 && (
                    <section className="rounded-xl border p-4">
                        <h2 className="mb-2 text-sm font-medium">
                            Feito no editor: {segments.length}{' '}
                            {segments.length === 1 ? 'troço' : 'troços'}
                        </h2>
                        <ol className="space-y-1 text-sm">
                            {segments.map((segment) => (
                                <li
                                    key={segment.position}
                                    className="flex items-center gap-2"
                                >
                                    <span
                                        className="h-1 w-4 shrink-0 rounded"
                                        style={{
                                            background:
                                                segment.kind === 'drawn'
                                                    ? legColors.optional
                                                    : legColors.stage,
                                        }}
                                    />
                                    <span className="flex-1">
                                        {segment.kind === 'drawn' ? (
                                            'Desenhado à mão'
                                        ) : segment.source ? (
                                            <>
                                                Reutilizado de{' '}
                                                <Link
                                                    href={show(
                                                        segment.source.id,
                                                    )}
                                                    className="font-medium text-forest hover:underline"
                                                >
                                                    {segment.source.name}
                                                </Link>{' '}
                                                por {segment.source.author}
                                            </>
                                        ) : (
                                            'Reutilizado de um trilho que já não é público'
                                        )}
                                    </span>
                                    <span className="text-muted-foreground tabular-nums">
                                        {formatDistance(segment.distance_m)}
                                    </span>
                                </li>
                            ))}
                        </ol>
                    </section>
                )}

                {track.description && (
                    <p className="whitespace-pre-line text-muted-foreground">
                        {track.description}
                    </p>
                )}
            </div>
        </>
    );
}

TrackShow.layout = (props: Props) => ({
    breadcrumbs: [
        { title: 'Explorar', href: explore() },
        { title: 'Trilhos', href: index() },
        { title: props.track.name, href: '#' },
    ],
});
