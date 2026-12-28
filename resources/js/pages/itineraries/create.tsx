import { Form, Head, Link } from '@inertiajs/react';
import ItineraryController from '@/actions/App/Http/Controllers/ItineraryController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { ItinerarySettingsFields } from '@/components/itinerary-settings-fields';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { formatDistance } from '@/lib/format';
import { clearTrackSelection } from '@/lib/track-selection';
import { create as createMenu } from '@/routes';
import { create } from '@/routes/itineraries';
import { index as tracksIndex } from '@/routes/tracks';
import type { SelectOption, Track } from '@/types';

type ChosenTrack = Pick<
    Track,
    'id' | 'name' | 'distance_m' | 'activity_type' | 'visibility'
>;

type Props = {
    activityTypes: SelectOption[];
    /** Trilhos escolhidos em "Explorar trilhos", um por dia. */
    tracks: ChosenTrack[];
};

export default function ItineraryCreate({ activityTypes, tracks }: Props) {
    const activities = new Set(tracks.map((t) => t.activity_type));
    const hasPrivate = tracks.some((t) => t.visibility === 'private');

    return (
        <>
            <Head title="Planear rota" />

            <div className="max-w-xl space-y-6 p-4 md:p-6">
                <Heading
                    title="Planear rota"
                    description={
                        tracks.length > 0
                            ? 'Dá um nome à rota. Cada trilho fica como um dia; a seguir podes mudar a ordem ou passar algum a opcional.'
                            : 'Dá um nome à rota. A seguir juntas os trilhos: um por dia, mais as variantes opcionais.'
                    }
                />

                {tracks.length > 0 && (
                    <div className="space-y-2 rounded-xl border p-4 text-sm">
                        <div className="flex justify-between gap-2">
                            <span className="font-medium">
                                {tracks.length === 1
                                    ? '1 trilho'
                                    : `${tracks.length} trilhos`}
                                {' · '}
                                {formatDistance(
                                    tracks.reduce(
                                        (sum, t) => sum + t.distance_m,
                                        0,
                                    ),
                                )}
                            </span>
                            <Link
                                href={tracksIndex()}
                                className="text-muted-foreground underline underline-offset-4"
                            >
                                Mudar a escolha
                            </Link>
                        </div>
                        <ol className="max-h-60 space-y-1 overflow-y-auto">
                            {tracks.map((track, i) => (
                                <li key={track.id} className="flex gap-3">
                                    <span className="w-12 shrink-0 text-muted-foreground">
                                        Dia {i + 1}
                                    </span>
                                    <span className="line-clamp-2 min-w-0 flex-1">
                                        {track.name}
                                    </span>
                                    <span className="shrink-0 text-muted-foreground">
                                        {formatDistance(track.distance_m)}
                                    </span>
                                </li>
                            ))}
                        </ol>
                        {hasPrivate && (
                            <p className="text-muted-foreground">
                                Escolheste trilhos privados: se a rota for
                                pública, quem a abrir também os vê.
                            </p>
                        )}
                    </div>
                )}

                <Form
                    {...ItineraryController.store.form()}
                    onSuccess={() => {
                        if (tracks.length > 0) {
                            clearTrackSelection();
                        }
                    }}
                    className="space-y-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <ItinerarySettingsFields
                                activityTypes={activityTypes}
                                errors={errors}
                                defaults={{
                                    activity_type:
                                        activities.size === 1
                                            ? tracks[0].activity_type
                                            : undefined,
                                    visibility: hasPrivate
                                        ? 'private'
                                        : undefined,
                                }}
                            />
                            {tracks.map((track) => (
                                <input
                                    key={track.id}
                                    type="hidden"
                                    name="tracks[]"
                                    value={track.id}
                                />
                            ))}
                            <InputError message={errors.tracks} />
                            <Button disabled={processing}>
                                {processing && <Spinner />}
                                Continuar para o planeador
                            </Button>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

ItineraryCreate.layout = {
    breadcrumbs: [
        { title: 'Criar', href: createMenu() },
        { title: 'Rota', href: create() },
    ],
};
