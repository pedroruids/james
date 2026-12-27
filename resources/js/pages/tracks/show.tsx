import { Form, Head, Link, usePage } from '@inertiajs/react';
import { Download, Eye, EyeOff, Scissors, Trash2 } from 'lucide-react';
import SealController from '@/actions/App/Http/Controllers/SealController';
import TrackController from '@/actions/App/Http/Controllers/TrackController';
import { ResizableMapFrame } from '@/components/resizable-map-frame';
import { SendToDevice } from '@/components/send-to-device';
import { SealButton } from '@/components/seal-button';
import { ElevationProfile } from '@/components/elevation-profile';
import { TrackMap } from '@/components/track-map';
import { TrackStats } from '@/components/track-stats';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatDistance } from '@/lib/format';
import { legColors } from '@/lib/itinerary';
import { create as createItinerary } from '@/routes/itineraries';
import { course, download, gpx, index, show, split } from '@/routes/tracks';
import type { SealSummary, Track } from '@/types';

type Segment = {
    position: number;
    kind: 'drawn' | 'reused';
    distance_m: number;
    source: { id: number; name: string; author: string } | null;
};

type Props = {
    track: Track;
    canUpdate: boolean;
    canDelete: boolean;
    segments: Segment[];
    seals: SealSummary;
    canSeal: boolean;
    canSplit: boolean;
};

export default function TrackShow({
    track,
    canUpdate,
    canDelete,
    segments,
    seals,
    canSeal,
    canSplit,
}: Props) {
    const { auth } = usePage().props;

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
                                    places: 0,
                                    url: (format) =>
                                        course.url([track.id, format]),
                                },
                            ]}
                            isPublic={track.visibility === 'public'}
                            addPlaces={
                                auth.user
                                    ? {
                                          href: createItinerary.url({
                                              query: { trilhos: track.id },
                                          }),
                                          text: 'Para levar sítios onde comer, dormir ou parar, cria uma rota com este trilho',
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

                <ResizableMapFrame storageKey="track" defaultHeight="55vh">
                    <TrackMap
                        tracks={[track]}
                        className="h-full overflow-hidden rounded-xl border"
                    />
                </ResizableMapFrame>

                {track.geometry && (
                    <section className="rounded-xl border p-4">
                        <h2 className="mb-2 text-sm font-medium">Altimetria</h2>
                        <ElevationProfile geometry={track.geometry} />
                    </section>
                )}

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
        { title: 'Trilhos', href: index() },
        { title: props.track.name, href: '#' },
    ],
});
