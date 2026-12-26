import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    BedDouble,
    Bike,
    Footprints,
    Merge,
    Minus,
    Plus,
    RotateCcw,
    Scissors,
} from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import TrackSplitController from '@/actions/App/Http/Controllers/TrackSplitController';
import InputError from '@/components/input-error';
import { selectClass } from '@/components/itinerary-settings-fields';
import { ResizableMapFrame } from '@/components/resizable-map-frame';
import { SplitMap } from '@/components/split-map';
import { SplitProfile } from '@/components/split-profile';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { formatDistance, formatElevation } from '@/lib/format';
import { estimateTimes } from '@/lib/itinerary';
import {
    cutRange,
    markName,
    sampleAt,
    stageColor,
    totalDistance,
} from '@/lib/stage-split';
import type {
    Lodging,
    SplitPlan,
    StageCut,
    TrackSample,
} from '@/lib/stage-split';
import { cn } from '@/lib/utils';
import { index, show } from '@/routes/tracks';
import type { SelectOption, TravelMode } from '@/types';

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
    activityTypes: (SelectOption & { mode: TravelMode | null })[];
    defaults: {
        name: string;
        activity_type: string;
        visibility: string;
        start_name: string;
        end_name: string;
    };
};

const modes = [
    { mode: 'foot', param: 'pe', label: 'A pé', icon: Footprints },
    { mode: 'bike', param: 'bicicleta', label: 'De bicicleta', icon: Bike },
] as const;

/** Sítios para dormir a mostrar em cada fim de etapa, e até que distância. */
const LODGINGS_SHOWN = 3;
const LODGINGS_WITHIN_M = 4000;

export default function TrackSplit({
    track,
    plan,
    lodgings,
    maxDays,
    minStageM,
    activityTypes,
    defaults,
}: Props) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [cuts, setCuts] = useState<StageCut[]>(() => fromPlan(plan));
    const [edited, setEdited] = useState(false);
    const [highlighted, setHighlighted] = useState<number | null>(null);
    const [planning, setPlanning] = useState(false);
    const [saving, setSaving] = useState(false);
    const [form, setForm] = useState(() => ({
        ...defaults,
        activity_type: activityFor(
            activityTypes,
            plan.mode,
            defaults.activity_type,
        ),
        starts_on: '',
    }));
    const setField = (field: keyof typeof form, value: string) =>
        setForm((current) => ({ ...current, [field]: value }));

    const { samples } = track;
    const total = totalDistance(samples);
    const ends = [0, ...cuts.map((c) => c.distance_m), total];
    const stages = ends.slice(1).map((end, i) => {
        const from = sampleAt(samples, ends[i]);
        const to = sampleAt(samples, end);

        return { distance: end - ends[i], gain: to[4] - from[4] };
    });

    const time = (distance: number, gain: number) =>
        estimateTimes(distance, gain)[plan.mode === 'foot' ? 'walk' : 'bike'];

    /** Pede outra sugestão ao servidor; sem `days`, também escolhe os dias. */
    const replan = (mode: TravelMode, days?: number) => {
        router.get(
            TrackSplitController.create.url(track.id),
            {
                modo: modes.find((m) => m.mode === mode)!.param,
                ...(days ? { dias: days } : {}),
            },
            {
                only: ['plan'],
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onStart: () => setPlanning(true),
                onFinish: () => setPlanning(false),
                onSuccess: (page) => {
                    setCuts(fromPlan(page.props.plan as SplitPlan));
                    setEdited(false);
                    setForm((current) => ({
                        ...current,
                        activity_type: activityFor(
                            activityTypes,
                            mode,
                            current.activity_type,
                        ),
                    }));
                },
            },
        );
    };

    const change = (next: (current: StageCut[]) => StageCut[]) => {
        setCuts(next);
        setEdited(true);
    };

    const moveCut = (i: number, distance: number) =>
        change((current) =>
            current.map((cut, k) =>
                k === i
                    ? {
                          ...cut,
                          distance_m: distance,
                          name: cut.auto ? markName(distance) : cut.name,
                      }
                    : cut,
            ),
        );

    const sleepAt = (i: number, lodging: Lodging) =>
        change((current) =>
            current.map((cut, k) =>
                k === i
                    ? {
                          distance_m: lodging.distance_m,
                          name: lodging.name,
                          auto: true,
                      }
                    : cut,
            ),
        );

    const renameCut = (i: number, name: string) =>
        change((current) =>
            current.map((cut, k) =>
                k === i ? { ...cut, name, auto: false } : cut,
            ),
        );

    const removeCut = (i: number) =>
        change((current) => current.filter((_, k) => k !== i));

    const halve = (i: number) => {
        const middle = (ends[i] + ends[i + 1]) / 2;
        change((current) => [
            ...current.slice(0, i),
            { distance_m: middle, name: markName(middle), auto: true },
            ...current.slice(i),
        ]);
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        router.post(
            TrackSplitController.store.url(track.id),
            {
                ...form,
                starts_on: form.starts_on || null,
                cuts: cuts.map((cut) => ({
                    distance_m: Math.round(cut.distance_m * 10) / 10,
                    name: cut.name.trim() || markName(cut.distance_m),
                })),
            },
            {
                preserveScroll: 'errors',
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
            },
        );
    };

    const days = stages.length;
    const cutsError =
        errors.cuts ??
        Object.entries(errors).find(([key]) => key.startsWith('cuts.'))?.[1];

    return (
        <>
            <Head title={`Dividir em etapas · ${track.name}`} />

            <form onSubmit={submit} className="flex flex-col gap-4 p-4">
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
                        {formatDistance(total)}
                        {track.has_elevation &&
                            ` · ↑ ${formatElevation(samples[samples.length - 1][4])}`}
                    </p>
                </header>

                <div className="flex flex-wrap items-center gap-x-6 gap-y-3 rounded-xl border bg-card p-3">
                    <div
                        role="radiogroup"
                        aria-label="Como vais"
                        className="inline-flex gap-1 rounded-full border p-1"
                    >
                        {modes.map(({ mode, label, icon: Icon }) => (
                            <button
                                key={mode}
                                type="button"
                                role="radio"
                                aria-checked={mode === plan.mode}
                                disabled={planning}
                                onClick={() =>
                                    mode !== plan.mode && replan(mode)
                                }
                                className={cn(
                                    'flex min-h-10 items-center gap-2 rounded-full px-4 text-sm font-semibold',
                                    mode === plan.mode
                                        ? 'bg-forest text-white'
                                        : 'text-muted-foreground hover:text-foreground',
                                )}
                            >
                                <Icon className="size-4" /> {label}
                            </button>
                        ))}
                    </div>

                    <div className="flex items-center gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            size="icon"
                            aria-label="Menos um dia"
                            disabled={planning || days <= 2}
                            onClick={() => replan(plan.mode, days - 1)}
                        >
                            <Minus />
                        </Button>
                        <span className="min-w-16 text-center font-display text-lg font-bold">
                            {days} {days === 1 ? 'dia' : 'dias'}
                        </span>
                        <Button
                            type="button"
                            variant="outline"
                            size="icon"
                            aria-label="Mais um dia"
                            disabled={planning || days >= maxDays}
                            onClick={() => replan(plan.mode, days + 1)}
                        >
                            <Plus />
                        </Button>
                    </div>

                    <p className="text-sm text-muted-foreground">
                        Em média {formatDistance(total / days)}
                        {track.has_elevation &&
                            ` e ↑ ${formatElevation(samples[samples.length - 1][4] / days)}`}{' '}
                        por dia
                    </p>

                    {planning && <Spinner />}
                    {edited && !planning && (
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            onClick={() => replan(plan.mode, plan.days)}
                        >
                            <RotateCcw /> Voltar à sugestão
                        </Button>
                    )}
                </div>

                <div className="flex flex-col gap-4 lg:flex-row lg:items-start">
                    <ol className="order-2 flex flex-col gap-2 lg:order-1 lg:w-96 lg:shrink-0">
                        <li>
                            <NameField
                                label="Começa em"
                                value={form.start_name}
                                onChange={(value) =>
                                    setField('start_name', value)
                                }
                                error={errors.start_name}
                            />
                        </li>
                        {stages.map((stage, i) => {
                            const cut = cuts[i];

                            return (
                                <li
                                    key={i}
                                    onMouseEnter={() => setHighlighted(i)}
                                    onMouseLeave={() => setHighlighted(null)}
                                    className="flex flex-col gap-2 rounded-xl border-2 bg-card p-3"
                                >
                                    <div className="flex items-center gap-2">
                                        <span
                                            className="h-1.5 w-5 rounded"
                                            style={{
                                                background: stageColor(i),
                                            }}
                                        />
                                        <span className="text-sm font-bold">
                                            Dia {i + 1}
                                        </span>
                                        <span className="ml-auto text-sm text-muted-foreground tabular-nums">
                                            {formatDistance(stage.distance)}
                                            {track.has_elevation &&
                                                ` · ↑ ${formatElevation(stage.gain)}`}{' '}
                                            · {time(stage.distance, stage.gain)}
                                        </span>
                                    </div>

                                    <NameField
                                        label="Acaba em"
                                        value={cut ? cut.name : form.end_name}
                                        onChange={(value) =>
                                            cut
                                                ? renameCut(i, value)
                                                : setField('end_name', value)
                                        }
                                        error={
                                            cut ? undefined : errors.end_name
                                        }
                                    />

                                    {cut && (
                                        <NearbyLodgings
                                            cut={cut}
                                            lodgings={lodgings}
                                            range={cutRange(
                                                cuts,
                                                i,
                                                total,
                                                minStageM,
                                            )}
                                            onChoose={(lodging) =>
                                                sleepAt(i, lodging)
                                            }
                                        />
                                    )}

                                    <div className="flex flex-wrap gap-1">
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            disabled={
                                                stage.distance <
                                                    minStageM * 2 ||
                                                days >= maxDays
                                            }
                                            onClick={() => halve(i)}
                                        >
                                            <Scissors /> Dividir ao meio
                                        </Button>
                                        {cut && cuts.length > 1 && (
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="sm"
                                                onClick={() => removeCut(i)}
                                            >
                                                <Merge /> Juntar ao dia seguinte
                                            </Button>
                                        )}
                                    </div>
                                </li>
                            );
                        })}
                    </ol>

                    <div className="order-1 flex min-w-0 flex-1 flex-col gap-3 lg:sticky lg:top-4 lg:order-2">
                        <ResizableMapFrame
                            storageKey="split"
                            defaultHeight="max(320px, 52vh)"
                        >
                            <SplitMap
                                samples={samples}
                                cuts={cuts}
                                lodgings={lodgings}
                                minStage={minStageM}
                                highlighted={highlighted}
                                onMove={moveCut}
                                className="h-full overflow-hidden rounded-xl border"
                            />
                        </ResizableMapFrame>
                        <section className="rounded-xl border bg-card p-4">
                            <SplitProfile
                                samples={samples}
                                cuts={cuts}
                                hasElevation={track.has_elevation}
                                minStage={minStageM}
                                onMove={moveCut}
                            />
                        </section>
                        <p className="text-sm text-muted-foreground">
                            Arrasta os números amarelos, no mapa ou na
                            altimetria, para mudar onde acaba cada dia.
                            {lodgings.length > 0 &&
                                ' Aproxima o mapa para ver os sítios para dormir (a azul).'}
                        </p>
                    </div>
                </div>

                <section className="grid gap-4 rounded-xl border bg-card p-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div className="grid gap-2 sm:col-span-2 lg:col-span-1">
                        <Label htmlFor="name">Nome da rota</Label>
                        <Input
                            id="name"
                            required
                            maxLength={200}
                            value={form.name}
                            onChange={(e) => setField('name', e.target.value)}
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
                                setField('activity_type', e.target.value)
                            }
                        >
                            {activityTypes
                                .filter(
                                    (type) =>
                                        type.mode === null ||
                                        type.mode === plan.mode,
                                )
                                .map((type) => (
                                    <option key={type.value} value={type.value}>
                                        {type.label}
                                    </option>
                                ))}
                        </select>
                        <InputError message={errors.activity_type} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="visibility">Quem vê a rota</Label>
                        <select
                            id="visibility"
                            className={selectClass}
                            value={form.visibility}
                            onChange={(e) =>
                                setField('visibility', e.target.value)
                            }
                        >
                            <option value="public">Pública</option>
                            <option value="unlisted">Quem tiver o link</option>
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
                        <Button disabled={saving || planning}>
                            {saving && <Spinner />}
                            Criar rota de {days} dias
                        </Button>
                        <Button variant="ghost" asChild>
                            <Link href={show(track.id)}>
                                Ficar só com o trilho
                            </Link>
                        </Button>
                        <InputError message={cutsError} />
                    </div>
                </section>
            </form>
        </>
    );
}

TrackSplit.layout = (props: Props) => ({
    breadcrumbs: [
        { title: 'Trilhos', href: index() },
        { title: props.track.name, href: show(props.track.id) },
        { title: 'Dividir em etapas', href: '#' },
    ],
});

function NameField({
    label,
    value,
    onChange,
    error,
}: {
    label: string;
    value: string;
    onChange: (value: string) => void;
    error?: string;
}) {
    return (
        <label className="grid gap-1">
            <span className="flex items-center gap-2">
                <span className="w-20 shrink-0 text-xs text-muted-foreground">
                    {label}
                </span>
                <Input
                    value={value}
                    maxLength={120}
                    onChange={(e) => onChange(e.target.value)}
                />
            </span>
            <InputError message={error} />
        </label>
    );
}

function NearbyLodgings({
    cut,
    lodgings,
    range: [from, to],
    onChoose,
}: {
    cut: StageCut;
    lodgings: Lodging[];
    range: [number, number];
    onChoose: (lodging: Lodging) => void;
}) {
    const gap = (l: Lodging) => Math.abs(l.distance_m - cut.distance_m);
    const near = lodgings
        .filter(
            (l) =>
                gap(l) <= LODGINGS_WITHIN_M &&
                l.distance_m >= from &&
                l.distance_m <= to,
        )
        .sort((a, b) => gap(a) - gap(b))
        .slice(0, LODGINGS_SHOWN);

    // Sem nenhum sítio conhecido no trilho todo, o aviso em cada dia só fazia ruído.
    if (lodgings.length === 0) {
        return null;
    }

    if (near.length === 0) {
        return (
            <p className="text-xs text-variant">
                Não conhecemos sítios para dormir a menos de 4 km deste ponto.
            </p>
        );
    }

    return (
        <ul className="flex flex-col gap-1 text-xs">
            {near.map((lodging) => {
                const chosen = gap(lodging) < 1;
                const along = lodging.distance_m - cut.distance_m;

                return (
                    <li key={lodging.id}>
                        <button
                            type="button"
                            disabled={chosen}
                            onClick={() => onChoose(lodging)}
                            className="flex min-h-7 w-full items-center gap-2 rounded-md px-1 text-left enabled:hover:bg-muted"
                        >
                            <BedDouble className="size-3.5 shrink-0 text-muted-foreground" />
                            <span
                                className={cn(
                                    'truncate',
                                    chosen && 'font-semibold',
                                )}
                            >
                                {lodging.name}
                            </span>
                            <span className="ml-auto shrink-0 text-muted-foreground">
                                {chosen
                                    ? 'acaba aqui'
                                    : `${formatDistance(Math.abs(along))} ${along < 0 ? 'antes' : 'depois'}`}
                            </span>
                        </button>
                    </li>
                );
            })}
        </ul>
    );
}

function fromPlan(plan: SplitPlan): StageCut[] {
    return plan.cuts.map((cut) => ({ ...cut, auto: true }));
}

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
