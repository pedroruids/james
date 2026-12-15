import { Form, Head } from '@inertiajs/react';
import { Download, Trash2 } from 'lucide-react';
import TrackController from '@/actions/App/Http/Controllers/TrackController';
import { ElevationProfile } from '@/components/elevation-profile';
import { TrackMap } from '@/components/track-map';
import { TrackStats } from '@/components/track-stats';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { download, index } from '@/routes/tracks';
import type { Track } from '@/types';

type Props = {
    track: Track;
    canDelete: boolean;
};

export default function TrackShow({ track, canDelete }: Props) {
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

                    <div className="flex gap-2">
                        <Button variant="outline" asChild>
                            <a href={download.url(track.id)}>
                                <Download /> {track.source_format.toUpperCase()}
                            </a>
                        </Button>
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

                <TrackStats track={track} />

                <TrackMap
                    tracks={[track]}
                    className="h-[55vh] overflow-hidden rounded-xl border"
                />

                {track.geometry && (
                    <section className="rounded-xl border p-4">
                        <h2 className="mb-2 text-sm font-medium">Altimetria</h2>
                        <ElevationProfile geometry={track.geometry} />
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
