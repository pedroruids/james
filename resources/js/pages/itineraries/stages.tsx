import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import ItineraryStagesController from '@/actions/App/Http/Controllers/ItineraryStagesController';
import InputError from '@/components/input-error';
import { StageEditor } from '@/components/stage-editor';
import type { StagesPayload } from '@/components/stage-editor';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import type { Lodging, SplitPlan, TrackSample } from '@/lib/stage-split';
import { library } from '@/routes';
import { edit, show } from '@/routes/itineraries';
import type { Ebike } from '@/types';

type Props = {
    itinerary: {
        slug: string;
        name: string;
        version: string;
        start_name: string;
        end_name: string;
    };
    line: { has_elevation: boolean; samples: TrackSample[] };
    plan: SplitPlan;
    lodgings: Lodging[];
    maxDays: number;
    canReplan: boolean;
    minStageM: number;
    ebike: Ebike | null;
    /** A última bicicleta elétrica que a pessoa indicou. */
    lastEbike: Ebike | null;
};

export default function ItineraryStages({
    itinerary,
    line,
    plan,
    lodgings,
    maxDays,
    canReplan,
    minStageM,
    ebike,
    lastEbike,
}: Props) {
    const [saving, setSaving] = useState(false);

    const save = (payload: StagesPayload) =>
        router.put(
            ItineraryStagesController.update.url(itinerary.slug),
            { version: itinerary.version, ...payload },
            {
                preserveScroll: 'errors',
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
            },
        );

    return (
        <>
            <Head title={`Ajustar etapas · ${itinerary.name}`} />

            <div className="flex flex-col gap-4 p-4">
                <header className="space-y-1">
                    <h1 className="font-display text-2xl font-bold">
                        Ajustar etapas
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        Muda onde acaba cada dia de{' '}
                        <Link
                            href={edit(itinerary.slug)}
                            className="font-medium text-forest hover:underline"
                        >
                            {itinerary.name}
                        </Link>
                        , à mão ou escolhendo onde vais dormir.
                    </p>
                </header>

                <StageEditor
                    url={ItineraryStagesController.edit.url(itinerary.slug)}
                    samples={line.samples}
                    hasElevation={line.has_elevation}
                    plan={plan}
                    lodgings={lodgings}
                    maxDays={maxDays}
                    minDays={1}
                    minStage={minStageM}
                    ebike={ebike}
                    lastEbike={lastEbike}
                    canReplan={canReplan}
                    startName={itinerary.start_name}
                    endName={itinerary.end_name}
                    resetTo="saved"
                >
                    {({ planning, edited, payload, error }) => (
                        <div className="flex flex-wrap items-center gap-3 rounded-xl border bg-card p-4">
                            <Button
                                type="button"
                                disabled={!edited || saving || planning}
                                onClick={() => save(payload)}
                            >
                                {saving && <Spinner />}
                                Guardar etapas
                            </Button>
                            <Button variant="ghost" asChild>
                                <Link href={edit(itinerary.slug)}>
                                    Cancelar
                                </Link>
                            </Button>
                            <p className="text-sm text-muted-foreground">
                                As variantes e as notas do feed continuam na
                                rota.
                            </p>
                            <InputError message={error} />
                        </div>
                    )}
                </StageEditor>
            </div>
        </>
    );
}

ItineraryStages.layout = (props: Props) => ({
    breadcrumbs: [
        { title: 'Os meus', href: library({ query: { ver: 'rotas' } }) },
        { title: props.itinerary.name, href: show(props.itinerary.slug) },
        { title: 'Ajustar etapas', href: '#' },
    ],
});
