import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import TrackSplitController from '@/actions/App/Http/Controllers/TrackSplitController';
import InputError from '@/components/input-error';
import { selectClass } from '@/components/itinerary-settings-fields';
import { StageEditor } from '@/components/stage-editor';
import type { StagesPayload } from '@/components/stage-editor';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { formatDistance, formatElevation } from '@/lib/format';
import { totalDistance } from '@/lib/stage-split';
import type { Lodging, SplitPlan, TrackSample } from '@/lib/stage-split';
import { explore } from '@/routes';
import { index, show } from '@/routes/tracks';
import type { Ebike, SelectOption, TravelMode } from '@/types';

type Props = {
    track: {
        id: number;
        name: string;
        /** Null se o trilho for meu. */
        author: string | null;
        has_elevation: boolean;
        samples: TrackSample[];
    };
    plan: SplitPlan;
    lodgings: Lodging[];
    maxDays: number;
    minStageM: number;
    /** A última bicicleta elétrica que a pessoa indicou. */
    lastEbike: Ebike | null;
    activityTypes: (SelectOption & { mode: TravelMode | null })[];
    defaults: {
        name: string;
        activity_type: string;
        visibility: string;
        start_name: string;
        end_name: string;
    };
};

export default function TrackSplit({
    track,
    plan,
    lodgings,
    maxDays,
    minStageM,
    lastEbike,
    activityTypes,
    defaults,
}: Props) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [saving, setSaving] = useState(false);
    const [form, setForm] = useState(() => ({
        name: defaults.name,
        activity_type: activityFor(
            activityTypes,
            plan.mode,
            defaults.activity_type,
        ),
        visibility: defaults.visibility,
        starts_on: '',
    }));
    const setField = (field: keyof typeof form, value: string) =>
        setForm((current) => ({ ...current, [field]: value }));

    const { samples } = track;

    const save = (payload: StagesPayload) =>
        router.post(
            TrackSplitController.store.url(track.id),
            { ...form, starts_on: form.starts_on || null, ...payload },
            {
                preserveScroll: 'errors',
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
            },
        );

    return (
        <>
            <Head title={`Dividir em etapas · ${track.name}`} />

            <div className="flex flex-col gap-4 p-4">
                <header className="space-y-1">
                    <h1 className="font-display text-2xl font-bold">
                        Dividir em etapas
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        <Link
                            href={show(track.id)}
                            className="font-medium text-forest hover:underline"
                        >
                            {track.name}
                        </Link>
                        {track.author && ` por ${track.author}`} ·{' '}
                        {formatDistance(totalDistance(samples))}
                        {track.has_elevation &&
                            ` · ↑ ${formatElevation(samples[samples.length - 1][4])}`}
                    </p>
                </header>

                <StageEditor
                    url={TrackSplitController.create.url(track.id)}
                    samples={samples}
                    hasElevation={track.has_elevation}
                    plan={plan}
                    lodgings={lodgings}
                    maxDays={maxDays}
                    minDays={2}
                    minStage={minStageM}
                    lastEbike={lastEbike}
                    startName={defaults.start_name}
                    endName={defaults.end_name}
                    onModeChange={(mode) =>
                        setField(
                            'activity_type',
                            activityFor(
                                activityTypes,
                                mode,
                                form.activity_type,
                            ),
                        )
                    }
                    resetTo="suggestion"
                >
                    {({ days, planning, payload, error }) => (
                        <section className="grid gap-4 rounded-xl border bg-card p-4 sm:grid-cols-2 lg:grid-cols-4">
                            <div className="grid gap-2 sm:col-span-2 lg:col-span-1">
                                <Label htmlFor="name">Nome da rota</Label>
                                <Input
                                    id="name"
                                    required
                                    maxLength={200}
                                    value={form.name}
                                    onChange={(e) =>
                                        setField('name', e.target.value)
                                    }
                                />
                                <InputError message={errors.name} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="activity_type">Atividade</Label>
                                <select
                                    id="activity_type"
                                    className={selectClass}
                                    value={form.activity_type}
                                    onChange={(e) =>
                                        setField(
                                            'activity_type',
                                            e.target.value,
                                        )
                                    }
                                >
                                    {activityTypes
                                        .filter(
                                            (type) =>
                                                type.mode === null ||
                                                type.mode === plan.mode,
                                        )
                                        .map((type) => (
                                            <option
                                                key={type.value}
                                                value={type.value}
                                            >
                                                {type.label}
                                            </option>
                                        ))}
                                </select>
                                <InputError message={errors.activity_type} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="visibility">
                                    Quem vê a rota
                                </Label>
                                <select
                                    id="visibility"
                                    className={selectClass}
                                    value={form.visibility}
                                    onChange={(e) =>
                                        setField('visibility', e.target.value)
                                    }
                                >
                                    <option value="public">Pública</option>
                                    <option value="unlisted">
                                        Quem tiver o link
                                    </option>
                                    <option value="private">
                                        Só eu e os convidados
                                    </option>
                                </select>
                                <InputError message={errors.visibility} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="starts_on">
                                    Data de início (opcional)
                                </Label>
                                <Input
                                    id="starts_on"
                                    type="date"
                                    value={form.starts_on}
                                    onChange={(e) =>
                                        setField('starts_on', e.target.value)
                                    }
                                />
                                <InputError message={errors.starts_on} />
                            </div>
                            <div className="flex flex-wrap items-center gap-3 sm:col-span-2 lg:col-span-4">
                                <Button
                                    type="button"
                                    disabled={saving || planning}
                                    onClick={() => save(payload)}
                                >
                                    {saving && <Spinner />}
                                    Criar rota de {days} dias
                                </Button>
                                <Button variant="ghost" asChild>
                                    <Link href={show(track.id)}>
                                        Ficar só com o trilho
                                    </Link>
                                </Button>
                                <InputError message={error} />
                            </div>
                        </section>
                    )}
                </StageEditor>
            </div>
        </>
    );
}

TrackSplit.layout = (props: Props) => ({
    breadcrumbs: [
        { title: 'Explorar', href: explore() },
        { title: 'Trilhos', href: index() },
        { title: props.track.name, href: show(props.track.id) },
        { title: 'Dividir em etapas', href: '#' },
    ],
});

/** Mantém a atividade se der para este modo; senão, a mais comum dele. */
function activityFor(
    types: Props['activityTypes'],
    mode: TravelMode,
    current: string,
): string {
    const type = types.find((t) => t.value === current);

    return type && (type.mode === null || type.mode === mode)
        ? current
        : mode === 'foot'
          ? 'hiking'
          : 'gravel';
}
