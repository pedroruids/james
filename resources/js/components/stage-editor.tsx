import { router, usePage } from '@inertiajs/react';
import {
    BatteryCharging,
    BedDouble,
    Bike,
    Footprints,
    Merge,
    Minus,
    Plus,
    RotateCcw,
    Scale,
    Scissors,
} from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { toast } from 'sonner';
import { BatteryBadge } from '@/components/battery-badge';
import { EbikeFields } from '@/components/ebike-fields';
import InputError from '@/components/input-error';
import { selectClass } from '@/components/itinerary-settings-fields';
import { ResizableMapFrame } from '@/components/resizable-map-frame';
import { SplitMap } from '@/components/split-map';
import { SplitProfile } from '@/components/split-profile';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import {
    batteryLevel,
    dailyShares,
    daysThatFit,
    emptyAt,
    isComplete,
} from '@/lib/ebike';
import { formatDistance, formatElevation } from '@/lib/format';
import { estimateTimes } from '@/lib/itinerary';
import {
    balanceCuts,
    cutRange,
    cutsFromPlan,
    isAt,
    markName,
    moveCut,
    newCut,
    sampleAt,
    sleepAt,
    sleepAtNearest,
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
import type { Ebike, TravelMode } from '@/types';

/** O que se guarda: nomes das pontas e fins de etapa. */
export type StagesPayload = {
    start_name: string;
    end_name: string;
    cuts: { distance_m: number; name: string; poi_id: number | null }[];
    /** Null se a bicicleta não for elétrica. */
    ebike: Ebike | null;
};

type Props = {
    /** Endereço da página: com `modo` e `dias` devolve outra sugestão (`plan`). */
    url: string;
    samples: TrackSample[];
    hasElevation: boolean;
    plan: SplitPlan;
    lodgings: Lodging[];
    maxDays: number;
    minDays: number;
    minStage: number;
    /** Falso se não der para repartir os dias todos de novo. */
    canReplan?: boolean;
    startName: string;
    endName: string;
    /** A bicicleta elétrica guardada na rota, e a última que a pessoa indicou. */
    ebike?: Ebike | null;
    lastEbike: Ebike | null;
    /** Sem isto não se pode trocar entre a pé e de bicicleta. */
    onModeChange?: (mode: TravelMode) => void;
    /** O botão de voltar atrás: à sugestão, ou ao que está guardado. */
    resetTo: 'suggestion' | 'saved';
    /** Campos e botões do fim da página. */
    children: (state: {
        days: number;
        planning: boolean;
        edited: boolean;
        payload: StagesPayload;
        error?: string;
    }) => ReactNode;
};

const modes = [
    { mode: 'foot', param: 'pe', label: 'A pé', icon: Footprints },
    { mode: 'bike', param: 'bicicleta', label: 'De bicicleta', icon: Bike },
] as const;

/** Sítios para dormir a mostrar em cada fim de etapa, e até que distância. */
const LODGINGS_SHOWN = 3;
const LODGINGS_WITHIN_M = 4000;

/**
 * Escolher onde acaba cada dia de um trilho ou de uma rota: na lista, no mapa,
 * na altimetria, ou a partir dos sítios onde se vai dormir.
 */
export function StageEditor({
    url,
    samples,
    hasElevation,
    plan,
    lodgings,
    maxDays,
    minDays,
    minStage,
    canReplan = true,
    startName: initialStart,
    endName: initialEnd,
    ebike: initialEbike = null,
    lastEbike,
    onModeChange,
    resetTo,
    children,
}: Props) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [cuts, setCuts] = useState<StageCut[]>(() => cutsFromPlan(plan));
    const [startName, setStartName] = useState(initialStart);
    const [endName, setEndName] = useState(initialEnd);
    const [chosenEbike, setEbike] = useState(initialEbike);
    const [moved, setMoved] = useState(false);
    const [highlighted, setHighlighted] = useState<number | null>(null);
    const [planning, setPlanning] = useState(false);

    const total = totalDistance(samples);
    const ends = [0, ...cuts.map((c) => c.distance_m), total];
    const stages = ends.slice(1).map((end, i) => {
        const from = sampleAt(samples, ends[i]);
        const to = sampleAt(samples, end);

        return { distance: end - ends[i], gain: to[4] - from[4] };
    });
    const days = stages.length;
    const ebike = plan.mode === 'bike' ? chosenEbike : null;
    const battery = isComplete(ebike) ? ebike : null;
    /** Parte da bateria que cada dia gasta, saindo sempre com ela cheia. */
    const shares = battery
        ? dailyShares(battery, samples, 0, ends.slice(1))
        : null;
    const emptyPoints = ends
        .slice(1)
        .map((end, i) =>
            battery ? emptyAt(battery, samples, ends[i], end) : null,
        );
    const overDays = (shares ?? []).flatMap((share, i) =>
        batteryLevel(share) === 'over' ? [i + 1] : [],
    );
    const tight = (shares ?? []).some((s) => batteryLevel(s) === 'tight');
    const fitDays =
        battery && canReplan && overDays.length > 0
            ? daysThatFit(
                  battery,
                  samples,
                  0,
                  total,
                  Math.max(2, days),
                  maxDays,
              )
            : null;
    const ebikeChanged =
        ebike?.battery_wh !== initialEbike?.battery_wh ||
        ebike?.assist !== initialEbike?.assist;
    const edited =
        moved || startName !== initialStart || endName !== initialEnd;
    const canBalance =
        cuts.some((c) => c.chosen) && cuts.some((c) => !c.chosen && !c.fixed);
    const resetLabel =
        resetTo === 'saved' ? 'Voltar ao que estava' : 'Voltar à sugestão';

    const time = (distance: number, gain: number) =>
        estimateTimes(distance, gain)[plan.mode === 'foot' ? 'walk' : 'bike'];

    /** Pede ao servidor outra lista de fins de etapa. */
    const fetchPlan = (
        query: Record<string, string | number>,
        done: () => void,
    ) => {
        router.get(url, query, {
            only: ['plan'],
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onStart: () => setPlanning(true),
            onFinish: () => setPlanning(false),
            onSuccess: (page) => {
                setCuts(cutsFromPlan(page.props.plan as SplitPlan));
                done();
            },
        });
    };

    /** Outra sugestão; sem `count`, o servidor também escolhe os dias. */
    const replan = (mode: TravelMode, count?: number, done?: () => void) =>
        fetchPlan(
            {
                modo: modes.find((m) => m.mode === mode)!.param,
                ...(count ? { dias: count } : {}),
            },
            () => {
                setMoved(resetTo === 'saved');
                done?.();
            },
        );

    const reset = () => {
        setStartName(initialStart);
        setEndName(initialEnd);

        if (resetTo === 'saved') {
            fetchPlan({}, () => setMoved(false));
        } else {
            replan(plan.mode, plan.days);
        }
    };

    const change = (next: (current: StageCut[]) => StageCut[]) => {
        setCuts(next);
        setMoved(true);
    };

    const move = (i: number, distance: number) =>
        change((current) =>
            current.map((cut, k) => (k === i ? moveCut(cut, distance) : cut)),
        );

    const sleep = (lodging: Lodging) => {
        const next = sleepAtNearest(cuts, lodging, total, minStage);

        if (next === cuts) {
            toast.info(
                'Nenhum dia pode acabar aqui: fica demasiado perto do fim de outra etapa.',
            );

            return;
        }

        change(() => next);
    };

    const renameCut = (i: number, name: string) =>
        change((current) =>
            current.map((cut, k) =>
                k === i ? { ...cut, name, named_at: null } : cut,
            ),
        );

    const removeCut = (i: number) =>
        change((current) => current.filter((_, k) => k !== i));

    const halve = (i: number) =>
        change((current) => [
            ...current.slice(0, i),
            newCut((ends[i] + ends[i + 1]) / 2),
            ...current.slice(i),
        ]);

    const payload: StagesPayload = {
        start_name: startName,
        end_name: endName,
        cuts: cuts.map((cut) => ({
            distance_m: Math.round(cut.distance_m * 10) / 10,
            name: cut.name.trim() || markName(cut.distance_m),
            poi_id: cut.poi_id,
        })),
        ebike,
    };
    const error =
        errors.cuts ??
        Object.entries(errors).find(([key]) => key.startsWith('cuts.'))?.[1];

    return (
        <>
            <div className="flex flex-wrap items-center gap-x-6 gap-y-3 rounded-xl border bg-card p-3">
                {onModeChange && (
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
                                    mode !== plan.mode &&
                                    replan(mode, undefined, () =>
                                        onModeChange(mode),
                                    )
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
                )}

                <div className="flex items-center gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        size="icon"
                        aria-label="Menos um dia"
                        disabled={!canReplan || planning || days <= 2}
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
                        disabled={!canReplan || planning || days >= maxDays}
                        onClick={() => replan(plan.mode, days + 1)}
                    >
                        <Plus />
                    </Button>
                </div>

                <p className="text-sm text-muted-foreground">
                    Em média {formatDistance(total / days)}
                    {hasElevation &&
                        ` e ↑ ${formatElevation(samples[samples.length - 1][4] / days)}`}{' '}
                    por dia
                </p>

                {planning && <Spinner />}
                {canBalance && !planning && (
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() =>
                            change((current) =>
                                balanceCuts(
                                    samples,
                                    current,
                                    lodgings,
                                    plan.mode,
                                    minStage,
                                ),
                            )
                        }
                    >
                        <Scale /> Equilibrar os outros dias
                    </Button>
                )}
                {edited && !planning && (
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        onClick={reset}
                    >
                        <RotateCcw /> {resetLabel}
                    </Button>
                )}
            </div>

            {plan.mode === 'bike' && (
                <section className="flex flex-wrap items-start gap-x-8 gap-y-3 rounded-xl border bg-card p-3">
                    <EbikeFields
                        value={chosenEbike}
                        last={lastEbike}
                        onChange={setEbike}
                    />
                    {shares && (
                        <div
                            className="grid max-w-xl min-w-64 flex-1 gap-2 text-sm"
                            aria-live="polite"
                        >
                            {overDays.length > 0 ? (
                                <p className="font-semibold text-variant">
                                    A bateria não chega para {dayList(overDays)}
                                    .
                                </p>
                            ) : (
                                <p className="font-semibold text-forest">
                                    {tight
                                        ? 'Uma carga por dia chega, mas há dias à justa.'
                                        : 'Uma carga por dia chega para todos os dias.'}
                                </p>
                            )}
                            {overDays.length > 0 && (
                                <p>
                                    Encurta{' '}
                                    {overDays.length === 1
                                        ? 'esse dia'
                                        : 'esses dias'}
                                    , pede menos ajuda ao motor ou conta com uma
                                    paragem para carregar.
                                </p>
                            )}
                            {fitDays !== null && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    className="w-fit"
                                    disabled={planning}
                                    onClick={() => replan(plan.mode, fitDays)}
                                >
                                    <BatteryCharging /> Repartir por {fitDays}{' '}
                                    dias
                                </Button>
                            )}
                            <p className="text-xs text-muted-foreground">
                                Estimativa pela distância
                                {hasElevation
                                    ? ' e pela subida'
                                    : ' (este trilho não tem altitude, e as subidas gastam muito mais)'}
                                , a sair todos os dias com a bateria cheia. O
                                frio, o vento e a carga gastam mais.
                            </p>
                        </div>
                    )}
                </section>
            )}

            <div className="flex flex-col gap-4 lg:flex-row lg:items-start">
                <ol className="order-2 flex flex-col gap-2 lg:order-1 lg:w-96 lg:shrink-0">
                    <li>
                        <NameField
                            label="Começa em"
                            value={startName}
                            onChange={setStartName}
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
                                        {hasElevation &&
                                            ` · ↑ ${formatElevation(stage.gain)}`}{' '}
                                        · {time(stage.distance, stage.gain)}
                                    </span>
                                </div>

                                {shares && (
                                    <BatteryBadge
                                        share={shares[i]}
                                        detail={
                                            emptyPoints[i] === null
                                                ? undefined
                                                : `Deve acabar ao fim de ${formatDistance(emptyPoints[i] - ends[i])}, a ${formatDistance(ends[i + 1] - emptyPoints[i])} do destino.`
                                        }
                                    />
                                )}

                                <NameField
                                    label="Acaba em"
                                    value={cut ? cut.name : endName}
                                    onChange={(value) =>
                                        cut
                                            ? renameCut(i, value)
                                            : setEndName(value)
                                    }
                                    error={cut ? undefined : errors.end_name}
                                />

                                {cut?.fixed && (
                                    <p className="text-xs text-muted-foreground">
                                        A etapa seguinte começa noutro sítio:
                                        este fim de dia não muda aqui.
                                    </p>
                                )}
                                {cut && !cut.fixed && (
                                    <NearbyLodgings
                                        cut={cut}
                                        lodgings={lodgings}
                                        range={cutRange(
                                            cuts,
                                            i,
                                            total,
                                            minStage,
                                        )}
                                        onChoose={(lodging) =>
                                            change((current) =>
                                                current.map((c, k) =>
                                                    k === i
                                                        ? sleepAt(c, lodging)
                                                        : c,
                                                ),
                                            )
                                        }
                                    />
                                )}

                                <div className="flex flex-wrap gap-1">
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        disabled={
                                            stage.distance < minStage * 2 ||
                                            days >= maxDays
                                        }
                                        onClick={() => halve(i)}
                                    >
                                        <Scissors /> Dividir ao meio
                                    </Button>
                                    {cut && !cut.fixed && days > minDays && (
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
                            minStage={minStage}
                            highlighted={highlighted}
                            onMove={move}
                            onSleep={sleep}
                            className="h-full overflow-hidden rounded-xl border"
                        />
                    </ResizableMapFrame>
                    <section className="rounded-xl border bg-card p-4">
                        <SplitProfile
                            samples={samples}
                            cuts={cuts}
                            hasElevation={hasElevation}
                            minStage={minStage}
                            withoutBattery={emptyPoints.flatMap(
                                (point, i): [number, number][] =>
                                    point === null
                                        ? []
                                        : [[point, ends[i + 1]]],
                            )}
                            onMove={move}
                        />
                        {overDays.length > 0 && (
                            <p className="mt-2 flex items-center gap-2 text-xs text-muted-foreground">
                                <span className="h-1.5 w-5 rounded bg-variant" />
                                Já sem bateria
                            </p>
                        )}
                    </section>
                    <p className="text-sm text-muted-foreground">
                        Arrasta os números amarelos, no mapa ou na altimetria,
                        para mudar onde acaba cada dia.
                        {lodgings.length > 0 &&
                            ' Aproxima o mapa para ver os sítios para dormir (a azul) e carrega num para acabares o dia lá.'}
                    </p>
                </div>
            </div>

            {children({
                days,
                planning,
                edited: edited || ebikeChanged,
                payload,
                error,
            })}
        </>
    );
}

/** "o dia 2", "os dias 2 e 5". */
function dayList(days: number[]): string {
    const last = days[days.length - 1];

    return days.length === 1
        ? `o dia ${last}`
        : `os dias ${days.slice(0, -1).join(', ')} e ${last}`;
}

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
    // Sem nenhum sítio conhecido no trilho todo, o aviso em cada dia só fazia ruído.
    if (lodgings.length === 0) {
        return null;
    }

    const gap = (l: Lodging) => Math.abs(l.distance_m - cut.distance_m);
    const possible = lodgings.filter(
        (l) => isAt(cut, l) || (l.distance_m >= from && l.distance_m <= to),
    );
    const near = possible
        .filter((l) => gap(l) <= LODGINGS_WITHIN_M)
        .sort((a, b) => gap(a) - gap(b))
        .slice(0, LODGINGS_SHOWN);

    return (
        <div className="flex flex-col gap-1 text-xs">
            {near.length === 0 && (
                <p className="text-variant">
                    Não conhecemos sítios para dormir a menos de 4 km deste
                    ponto.
                </p>
            )}
            {near.map((lodging) => {
                const here = isAt(cut, lodging);
                const along = lodging.distance_m - cut.distance_m;

                return (
                    <button
                        key={lodging.id}
                        type="button"
                        aria-pressed={here && cut.chosen}
                        onClick={() => onChoose(lodging)}
                        className="flex min-h-8 w-full items-center gap-2 rounded-md px-1 text-left hover:bg-muted"
                    >
                        <BedDouble
                            className={cn(
                                'size-3.5 shrink-0',
                                here ? 'text-forest' : 'text-muted-foreground',
                            )}
                        />
                        <span
                            className={cn('truncate', here && 'font-semibold')}
                        >
                            {lodging.name}
                        </span>
                        <span className="ml-auto shrink-0 text-muted-foreground">
                            {here
                                ? cut.chosen
                                    ? 'durmo aqui'
                                    : 'acaba aqui'
                                : `${formatDistance(Math.abs(along))} ${along < 0 ? 'antes' : 'depois'}`}
                        </span>
                    </button>
                );
            })}
            {possible.length > near.length && (
                <select
                    className={cn(selectClass, 'h-8 text-xs')}
                    aria-label="Dormir noutro sítio"
                    value=""
                    onChange={(event) => {
                        const lodging = possible.find(
                            (l) => l.id === Number(event.target.value),
                        );

                        if (lodging) {
                            onChoose(lodging);
                        }
                    }}
                >
                    <option value="">Dormir noutro sítio…</option>
                    {possible.map((lodging) => (
                        <option key={lodging.id} value={lodging.id}>
                            {markName(lodging.distance_m)} · {lodging.name}
                        </option>
                    ))}
                </select>
            )}
        </div>
    );
}
