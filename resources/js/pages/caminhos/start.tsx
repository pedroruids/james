import { Head, router, usePage } from '@inertiajs/react';
import { BatteryCharging, Minus, Plus } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { EbikeFields } from '@/components/ebike-fields';
import InputError from '@/components/input-error';
import { selectClass } from '@/components/itinerary-settings-fields';
import { LegsMap } from '@/components/legs-map';
import type { MapPlace } from '@/components/legs-map';
import { ModeSwitch } from '@/components/mode-switch';
import { PlacePicker } from '@/components/place-picker';
import type { BeyondPlace, RoutePlace } from '@/components/place-picker';
import { ResizableMapFrame } from '@/components/resizable-map-frame';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useSmallScreen } from '@/hooks/use-small-screen';
import { CAMINHOS_TITLE, caminhoNoun, doCaminho } from '@/lib/caminhos';
import {
    batteryLevel,
    batteryPercent,
    dailyShares,
    daysThatFit,
    evenEnds,
    isComplete,
} from '@/lib/ebike';
import { formatDistance, formatDuration } from '@/lib/format';
import { travelMinutes } from '@/lib/itinerary';
import {
    lineBetween,
    markName,
    nearestDistance,
    sampleAt,
    totalDistance,
} from '@/lib/stage-split';
import type { TrackSample } from '@/lib/stage-split';
import { cn } from '@/lib/utils';
import {
    index,
    link as linkRoute,
    show,
    start,
    store,
} from '@/routes/caminhos';
import type {
    Bbox,
    CaminhoSummary,
    Ebike,
    ItineraryLeg,
    TravelMode,
} from '@/types';

type Props = {
    caminho: CaminhoSummary;
    mode: TravelMode;
    samples: TrackSample[];
    /** Início, fins de etapa e fim do plano oficial. */
    places: RoutePlace[];
    /** Para onde se pode continuar depois do fim. */
    beyond: BeyondPlace[];
    dailyMinutes: number;
    /** O servidor sabe calcular o caminho de um ponto qualquer até ao Caminho. */
    canLink: boolean;
    maxDays: number;
    /** A última bicicleta elétrica que a pessoa indicou. */
    lastEbike: Ebike | null;
};

type Point = { lat: number; lon: number };
type Place = Point & { name: string };
type LonLat = [number, number];

/** Até aqui (m) conta como estando no Caminho. */
const ON_ROUTE_M = 1000;
/** O mais curto que uma rota pode ser (m), como no servidor. */
const MIN_ROUTE_M = 500;
/** Um destino a menos disto (m) de uma terra é essa terra. */
const SAME_PLACE_M = 10000;
/** Mais longe do que isto (m) do Caminho, o ponto mais perto já não diz nada. */
const NEARBY_M = 10000;

export default function CaminhoStart(props: Props) {
    // Cada modo tem o seu traçado: ao mudar, a escolha recomeça.
    return <Planner key={props.mode} {...props} />;
}

function Planner({
    caminho,
    mode,
    samples,
    places,
    beyond,
    dailyMinutes,
    canLink,
    maxDays,
    lastEbike,
}: Props) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const total = totalDistance(samples);
    const [from, setFrom] = useState<RoutePlace>(places[0]);
    const [to, setTo] = useState<RoutePlace>(places[places.length - 1]);
    /** Partida fora do Caminho; `from` é então onde se entra nele. */
    const [away, setAway] = useState<Place | null>(null);
    /** Destino depois do fim deste Caminho; `to` é então o fim dele. */
    const [further, setFurther] = useState<BeyondPlace | null>(null);
    /** Sítio em que se está na lista, ainda por escolher. */
    const [browsing, setBrowsing] = useState<MapPlace | null>(null);
    /** Destino pedido fora do Caminho: fica à vista no mapa. */
    const [asked, setAsked] = useState<Place | null>(null);
    const [endNote, setEndNote] = useState<string | null>(null);
    const [marking, setMarking] = useState<'start' | 'end'>('start');
    const [days, setDays] = useState<number | null>(null);
    const [startsOn, setStartsOn] = useState('');
    const [chosenEbike, setEbike] = useState<Ebike | null>(null);
    const [saving, setSaving] = useState(false);

    const link = useLink(
        caminho.slug,
        mode,
        canLink ? away : null,
        samples,
        from,
    );
    // Num Caminho de Santiago diz-se "Caminho"; numa Grande Rota, "percurso".
    const noun = caminhoNoun(caminho);
    const current = caminho.modes.find((m) => m.mode === mode);
    const nearest = useMemo(
        () => (away ? closest(samples, away) : null),
        [samples, away],
    );

    const valid = to.distance_m - from.distance_m >= MIN_ROUTE_M;
    const onCaminho = Math.max(0, to.distance_m - from.distance_m);
    const linkM = link.line ? lineLength(link.line) : 0;
    const gain =
        sampleAt(samples, to.distance_m)[4] -
        sampleAt(samples, from.distance_m)[4];
    const minutes = travelMinutes(onCaminho + linkM, Math.max(0, gain), mode);
    const suggested = Math.max(1, Math.ceil(minutes / dailyMinutes));
    const ebike = mode === 'bike' ? chosenEbike : null;
    const battery = useMemo(() => {
        if (!isComplete(ebike) || !valid) {
            return null;
        }

        // Aproximado: no servidor, a ligação e onde se dorme mexem um pouco nos dias.
        const ends =
            days === null
                ? [
                      ...places
                          .map((p) => p.distance_m)
                          .filter(
                              (m) =>
                                  m > from.distance_m + 1 &&
                                  m < to.distance_m - 1,
                          ),
                      to.distance_m,
                  ]
                : evenEnds(samples, from.distance_m, to.distance_m, days);
        const shares = dailyShares(ebike, samples, from.distance_m, ends);
        const over = shares.filter((s) => batteryLevel(s) === 'over').length;

        return {
            days: shares.length,
            over,
            most: Math.max(...shares),
            fit:
                over > 0
                    ? daysThatFit(
                          ebike,
                          samples,
                          from.distance_m,
                          to.distance_m,
                          shares.length,
                          maxDays,
                      )
                    : null,
        };
    }, [ebike, valid, days, places, samples, from, to, maxDays]);
    const minimum = current?.compostela_km;
    // A Compostela conta os últimos quilómetros até Santiago.
    const reachesEnd = total - to.distance_m < ON_ROUTE_M;

    const fromCaminho = (place: Point) => {
        const { gap } = closest(samples, place);

        return gap <= ON_ROUTE_M
            ? `no ${noun}`
            : `a ${formatDistance(gap)} do ${noun}`;
    };

    const pickBeyond = (place: BeyondPlace) => {
        setTo(places[places.length - 1]);
        setFurther(place);
        setAsked(null);
        setEndNote(
            `Vais até ${places[places.length - 1].name} e continuas pelo ${place.caminho}: mais ${formatDistance(place.distance_m)}, em ${place.stages} ${place.stages === 1 ? 'etapa' : 'etapas'}.`,
        );
    };

    const pickElsewhere = (which: 'start' | 'end', place: Place) => {
        const { distance, gap } = closest(samples, place);

        const past = beyond
            .filter((b) => metres(b, place) < Math.min(SAME_PLACE_M, gap / 2))
            .sort((a, b) => metres(a, place) - metres(b, place))[0];

        if (which === 'end' && past) {
            pickBeyond(past);
        } else if (which === 'end' && gap > NEARBY_M) {
            setAsked(place);
            setEndNote(
                `${place.name} fica a ${formatDistance(gap)} deste ${noun}, em linha reta. Escolhe um fim mais perto; depois podes adicionar etapas à rota.`,
            );
        } else if (which === 'end') {
            setFurther(null);
            setAsked(gap > ON_ROUTE_M ? place : null);
            setTo({
                name: gap <= ON_ROUTE_M ? place.name : `Perto de ${place.name}`,
                distance_m: distance,
            });
            setEndNote(
                gap <= ON_ROUTE_M
                    ? null
                    : `${place.name} fica a ${formatDistance(gap)} do ${noun}. A rota acaba no ponto mais perto.`,
            );
        } else if (gap <= ON_ROUTE_M) {
            setAway(null);
            setFrom({ name: place.name, distance_m: distance });
        } else {
            setAway(place);
            setFrom({
                name: `Entrada no ${noun} (${markName(distance)})`,
                distance_m: distance,
            });
        }
    };

    const mark = (point: Point) => {
        const { distance, gap } = closest(samples, point);
        const stop = places.find(
            (p) => Math.abs(p.distance_m - distance) < 500,
        );
        const name = stop?.name ?? markName(distance);

        if (marking === 'end') {
            // Um clique ao lado da linha quer dizer aquele ponto dela.
            setEndNote(null);
            setFurther(null);
            setAsked(null);
            setTo({ name, distance_m: distance });
        } else {
            pickElsewhere('start', {
                ...point,
                name: gap <= ON_ROUTE_M ? name : 'Ponto marcado',
            });
        }
    };

    const save = () =>
        router.post(
            store.url(caminho.slug),
            {
                modo: current?.param ?? 'pe',
                start_m: Math.round(from.distance_m * 10) / 10,
                start_name: from.name,
                end_m: Math.round(to.distance_m * 10) / 10,
                end_name: to.name,
                beyond: further?.key ?? null,
                link:
                    away && link.line
                        ? {
                              name: away.name,
                              from: { lat: away.lat, lon: away.lon },
                              to: pointAt(samples, from.distance_m),
                          }
                        : null,
                days,
                starts_on: startsOn || null,
                ebike,
            },
            {
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
            },
        );

    const legs = useMemo(
        () =>
            mapLegs(
                samples,
                from.distance_m,
                to.distance_m,
                away,
                link.line,
                further?.line ?? null,
            ),
        [samples, from, to, away, link.line, further],
    );

    const end = further ?? pointAt(samples, to.distance_m);
    const map = (
        <LegsMap
            legs={legs}
            highlightedId={LEG.chosen}
            entries={[
                {
                    id: 1,
                    ...(away ?? pointAt(samples, from.distance_m)),
                    color: '#1e4634',
                },
                { id: 2, lat: end.lat, lon: end.lon, color: '#b4501c' },
            ]}
            preview={browsing ?? asked}
            onMapClick={mark}
            className="h-full overflow-hidden rounded-xl border"
        />
    );
    // No telemóvel o mapa fica muito abaixo: um pequeno mostra logo a escolha.
    const small = useSmallScreen();

    return (
        <>
            <Head title={`${doCaminho(caminho)}: ${caminho.name}`} />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <header className="max-w-2xl">
                    <p className="text-muted-foreground">{caminho.name}</p>
                    <h1 className="font-display text-3xl leading-tight font-bold">
                        {doCaminho(caminho)}
                    </h1>
                    <p className="mt-1 text-muted-foreground">
                        Escolhe de onde sais e até onde vais. Criamos uma rota
                        tua, que só tu vês, e a seguir marcas onde dormir, comer
                        e o que visitar.
                    </p>
                </header>

                <div className="flex flex-col gap-6 lg:flex-row lg:items-start">
                    <div className="flex flex-col gap-6 lg:w-96 lg:shrink-0">
                        <div className="grid gap-2">
                            <span className="text-sm font-medium">
                                Como vais?
                            </span>
                            <div>
                                <ModeSwitch
                                    mode={mode}
                                    only={caminho.modes.map((m) => m.mode)}
                                    href={(modo) =>
                                        start.url(caminho.slug, {
                                            query: { modo },
                                        })
                                    }
                                />
                            </div>
                            {mode === 'bike' && (
                                <EbikeFields
                                    value={chosenEbike}
                                    last={lastEbike}
                                    onChange={setEbike}
                                />
                            )}
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="inicio">De onde sais?</Label>
                            <PlacePicker
                                id="inicio"
                                value={away?.name ?? from.name}
                                places={places.slice(0, -1)}
                                near={pointAt(samples, from.distance_m)}
                                onPickRoute={(place) => {
                                    setAway(null);
                                    setFrom(place);
                                }}
                                onPickElsewhere={(p) =>
                                    pickElsewhere('start', p)
                                }
                                onPreview={setBrowsing}
                                describe={fromCaminho}
                                noun={noun}
                                locate={(p) => pointAt(samples, p.distance_m)}
                            />
                            <InputError
                                message={errors.start_m ?? errors.link}
                            />

                            {away && small && <div className="h-56">{map}</div>}
                            {away && nearest && (
                                <div className="grid gap-2 rounded-xl border border-caminho bg-caminho/10 p-3 text-sm">
                                    <p>
                                        <strong>{away.name}</strong> fica a{' '}
                                        {formatDistance(nearest.gap)} do {noun},
                                        em linha reta.
                                    </p>
                                    <Label htmlFor="entrada">
                                        Onde entras no {noun}?
                                    </Label>
                                    <select
                                        id="entrada"
                                        className={selectClass}
                                        value={
                                            places.some((p) => p === from)
                                                ? String(places.indexOf(from))
                                                : ''
                                        }
                                        onChange={(e) =>
                                            e.target.value === ''
                                                ? pickElsewhere('start', away)
                                                : setFrom(
                                                      places[
                                                          Number(e.target.value)
                                                      ],
                                                  )
                                        }
                                    >
                                        <option value="">
                                            No ponto mais perto (
                                            {markName(nearest.distance)})
                                        </option>
                                        {places.slice(0, -1).map((p, i) => (
                                            <option key={i} value={i}>
                                                {p.name}, a{' '}
                                                {formatDistance(
                                                    metres(
                                                        away,
                                                        pointAt(
                                                            samples,
                                                            p.distance_m,
                                                        ),
                                                    ),
                                                )}
                                            </option>
                                        ))}
                                    </select>
                                    <p
                                        className="text-muted-foreground"
                                        aria-live="polite"
                                    >
                                        {link.loading
                                            ? 'A procurar caminho até lá…'
                                            : link.line
                                              ? `São ${formatDistance(linkM)} até ao ${noun}, que entram na tua rota.`
                                              : `${link.error ?? 'O james ainda não sabe traçar o caminho até lá.'} A rota começa na entrada do ${noun}; depois podes juntar-lhe um GPX da ligação.`}
                                    </p>
                                </div>
                            )}
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="fim">Até onde vais?</Label>
                            <PlacePicker
                                id="fim"
                                value={further?.name ?? to.name}
                                places={places.slice(1)}
                                beyond={beyond}
                                onPickBeyond={pickBeyond}
                                near={pointAt(samples, to.distance_m)}
                                onPickRoute={(place) => {
                                    setEndNote(null);
                                    setFurther(null);
                                    setAsked(null);
                                    setTo(place);
                                }}
                                onPickElsewhere={(p) => pickElsewhere('end', p)}
                                onPreview={setBrowsing}
                                describe={fromCaminho}
                                noun={noun}
                                locate={(p) => pointAt(samples, p.distance_m)}
                            />
                            {endNote && (
                                <p className="text-sm text-muted-foreground">
                                    {endNote}
                                </p>
                            )}
                            {small && (further || asked) && (
                                <div className="h-56">{map}</div>
                            )}
                            <InputError
                                message={
                                    valid
                                        ? errors.end_m
                                        : 'O fim tem de ficar depois do início.'
                                }
                            />
                        </div>

                        <fieldset className="grid gap-2">
                            <legend className="mb-2 text-sm font-medium">
                                Em quantos dias?
                            </legend>
                            <DaysOption
                                checked={days === null}
                                onChange={() => setDays(null)}
                                title={`Com as etapas do ${noun}`}
                                text="Cada dia acaba nas localidades habituais."
                            />
                            <DaysOption
                                checked={days !== null}
                                onChange={() =>
                                    setDays(Math.min(maxDays, suggested))
                                }
                                title="Escolho os dias"
                                text="Repartimos o esforço por igual, a acabar onde haja onde dormir."
                            />
                            {days !== null && (
                                <div className="flex items-center gap-2">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="icon"
                                        aria-label="Menos um dia"
                                        disabled={days <= 1}
                                        onClick={() => setDays(days - 1)}
                                    >
                                        <Minus />
                                    </Button>
                                    <span
                                        className="min-w-16 text-center font-display text-lg font-bold"
                                        aria-live="polite"
                                    >
                                        {days} {days === 1 ? 'dia' : 'dias'}
                                    </span>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="icon"
                                        aria-label="Mais um dia"
                                        disabled={days >= maxDays}
                                        onClick={() => setDays(days + 1)}
                                    >
                                        <Plus />
                                    </Button>
                                    <span className="text-sm text-muted-foreground">
                                        {formatDistance(
                                            (onCaminho + linkM) / days,
                                        )}{' '}
                                        por dia, cerca de{' '}
                                        {formatDuration(
                                            Math.round(minutes / days) * 60,
                                        )}
                                    </span>
                                </div>
                            )}
                            {days !== null && further && (
                                <p className="text-sm text-muted-foreground">
                                    Estes dias são até {to.name}. Depois
                                    juntam-se as {further.stages} do{' '}
                                    {further.caminho}.
                                </p>
                            )}
                            <InputError message={errors.days} />
                            {battery && (
                                <div
                                    className="grid gap-2 rounded-xl border bg-card p-3 text-sm"
                                    aria-live="polite"
                                >
                                    {battery.over > 0 ? (
                                        <p className="font-semibold text-variant">
                                            {battery.days === 1
                                                ? 'A bateria não chega para este dia'
                                                : `A bateria não chega em ${battery.over} de ${battery.days} dias`}
                                            : o mais duro pede cerca de{' '}
                                            {batteryPercent(battery.most)}.
                                        </p>
                                    ) : (
                                        <p className="font-semibold text-forest">
                                            Uma carga por dia chega: o dia mais
                                            duro gasta cerca de{' '}
                                            {batteryPercent(battery.most)}.
                                        </p>
                                    )}
                                    {battery.fit !== null && (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            className="w-fit"
                                            onClick={() => setDays(battery.fit)}
                                        >
                                            <BatteryCharging /> Fazer em{' '}
                                            {battery.fit} dias
                                        </Button>
                                    )}
                                    <p className="text-xs text-muted-foreground">
                                        Estimativa pela distância e pela subida,
                                        a sair todos os dias com a bateria
                                        cheia.
                                        {link.line &&
                                            ` Não conta com a ligação até ao ${noun}.`}
                                        {further &&
                                            ` Não conta com as etapas depois de ${to.name}.`}
                                    </p>
                                </div>
                            )}
                        </fieldset>

                        <div className="grid gap-2">
                            <Label htmlFor="starts_on">
                                Quando partes? (opcional)
                            </Label>
                            <Input
                                id="starts_on"
                                type="date"
                                className="bg-card"
                                value={startsOn}
                                onChange={(e) => setStartsOn(e.target.value)}
                            />
                            <InputError message={errors.starts_on} />
                        </div>

                        <div
                            className="rounded-2xl bg-card p-4"
                            aria-live="polite"
                        >
                            <p className="font-display text-xl font-bold">
                                {formatDistance(
                                    onCaminho +
                                        linkM +
                                        (further?.distance_m ?? 0),
                                )}
                                {days !== null &&
                                    ` · ${days + (further?.stages ?? 0)} ${days + (further?.stages ?? 0) === 1 ? 'dia' : 'dias'}`}
                            </p>
                            <p className="text-sm text-muted-foreground">
                                {link.line
                                    ? `${formatDistance(linkM)} até ao ${noun} e ${formatDistance(onCaminho)} nele.`
                                    : `De ${from.name} a ${further?.name ?? to.name}.`}
                            </p>
                            {minimum && reachesEnd && valid && (
                                <p className="text-sm text-muted-foreground">
                                    {onCaminho >= minimum * 1000
                                        ? `Passa os ${minimum} km pedidos para a Compostela.`
                                        : `Fica abaixo dos ${minimum} km pedidos para a Compostela.`}
                                </p>
                            )}
                            {minimum && !reachesEnd && (
                                <p className="text-sm text-muted-foreground">
                                    Para teres a Compostela, a rota tem de
                                    chegar a Santiago.
                                </p>
                            )}
                        </div>

                        <Button
                            size="lg"
                            disabled={saving || !valid || link.loading}
                            className="self-start"
                            onClick={save}
                        >
                            {saving && <Spinner />}
                            Criar a minha rota
                        </Button>
                    </div>

                    <div className="flex min-w-0 flex-1 flex-col gap-3 lg:sticky lg:top-4">
                        <div className="flex flex-wrap items-center gap-2 text-sm">
                            <span>Ou marca no mapa:</span>
                            {(
                                [
                                    ['start', 'De onde saio'],
                                    ['end', 'Até onde vou'],
                                ] as const
                            ).map(([key, label]) => (
                                <button
                                    key={key}
                                    type="button"
                                    aria-pressed={marking === key}
                                    onClick={() => setMarking(key)}
                                    className={cn(
                                        'min-h-10 rounded-full border px-4 font-semibold',
                                        marking === key
                                            ? 'border-forest bg-forest text-white'
                                            : 'bg-card text-muted-foreground',
                                    )}
                                >
                                    {label}
                                </button>
                            ))}
                        </div>
                        <ResizableMapFrame
                            storageKey="caminho-start"
                            defaultHeight="max(360px, 70vh)"
                        >
                            {map}
                        </ResizableMapFrame>
                    </div>
                </div>
            </div>
        </>
    );
}

CaminhoStart.layout = (props: Props) => ({
    breadcrumbs: [
        { title: CAMINHOS_TITLE, href: index() },
        { title: props.caminho.name, href: show(props.caminho.slug) },
        {
            title: doCaminho(props.caminho),
            href: start(props.caminho.slug),
        },
    ],
});

function DaysOption({
    checked,
    onChange,
    title,
    text,
}: {
    checked: boolean;
    onChange: () => void;
    title: string;
    text: string;
}) {
    return (
        <label
            className={cn(
                'flex cursor-pointer items-start gap-3 rounded-xl border-2 bg-card p-3',
                checked ? 'border-forest' : 'border-border',
            )}
        >
            <input
                type="radio"
                name="dias"
                checked={checked}
                onChange={onChange}
                className="mt-1 accent-forest"
            />
            <span>
                <span className="block font-semibold">{title}</span>
                <span className="block text-sm text-muted-foreground">
                    {text}
                </span>
            </span>
        </label>
    );
}

/** Caminho de fora até à entrada, calculado no servidor. */
function useLink(
    slug: string,
    mode: TravelMode,
    away: Place | null,
    samples: TrackSample[],
    from: RoutePlace,
) {
    const [state, setState] = useState<{
        line: LonLat[] | null;
        loading: boolean;
        error: string | null;
    }>({ line: null, loading: false, error: null });

    useEffect(() => {
        if (!away) {
            setState({ line: null, loading: false, error: null });

            return;
        }

        const controller = new AbortController();
        setState({ line: null, loading: true, error: null });
        fetch(
            linkRoute.url(slug, {
                query: {
                    modo: mode === 'bike' ? 'bicicleta' : 'pe',
                    from: { lat: away.lat, lon: away.lon },
                    to: pointAt(samples, from.distance_m),
                },
            }),
            {
                headers: { Accept: 'application/json' },
                signal: controller.signal,
            },
        )
            .then(async (response) => {
                const body = (await response.json()) as {
                    coordinates?: LonLat[];
                    message?: string;
                };
                setState({
                    line: response.ok ? (body.coordinates ?? null) : null,
                    loading: false,
                    error: response.ok ? null : (body.message ?? null),
                });
            })
            .catch(() => {
                if (!controller.signal.aborted) {
                    setState({
                        line: null,
                        loading: false,
                        error: 'Não conseguimos procurar o caminho até lá.',
                    });
                }
            });

        return () => controller.abort();
    }, [slug, mode, away, samples, from]);

    return state;
}

function pointAt(samples: TrackSample[], distance: number): Point {
    const [lon, lat] = sampleAt(samples, distance);

    return { lat, lon };
}

function closest(samples: TrackSample[], point: Point) {
    const distance = nearestDistance(
        samples,
        [point.lon, point.lat],
        0,
        totalDistance(samples),
    );

    return { distance, gap: metres(point, pointAt(samples, distance)) };
}

/** Metros em linha reta. */
function metres(a: Point, b: Point): number {
    const rad = Math.PI / 180;
    const h =
        Math.sin(((b.lat - a.lat) * rad) / 2) ** 2 +
        Math.cos(a.lat * rad) *
            Math.cos(b.lat * rad) *
            Math.sin(((b.lon - a.lon) * rad) / 2) ** 2;

    return 2 * 6371000 * Math.asin(Math.sqrt(h));
}

function lineLength(line: LonLat[]): number {
    return line
        .slice(1)
        .reduce(
            (sum, [lon, lat], i) =>
                sum +
                metres({ lon: line[i][0], lat: line[i][1] }, { lon, lat }),
            0,
        );
}

const LEG = { before: 1, chosen: 2, after: 3, link: 4, further: 5 } as const;

/** O Caminho todo esbatido, a parte escolhida a amarelo e a ligação tracejada. */
function mapLegs(
    samples: TrackSample[],
    from: number,
    to: number,
    away: Place | null,
    link: LonLat[] | null,
    further: LonLat[] | null,
): ItineraryLeg[] {
    const total = totalDistance(samples);
    const entry = pointAt(samples, from);
    const legs: ItineraryLeg[] = [];
    const add = (id: number, kind: 'stage' | 'optional', line: LonLat[]) =>
        line.length > 1 &&
        legs.push({
            id,
            kind,
            position: id,
            day: null,
            label: '',
            name: '',
            alternative_to_id: null,
            alternative_to_label: null,
            track: {
                id,
                name: '',
                distance_m: 0,
                elevation_gain_m: null,
                elevation_loss_m: null,
                max_elevation_m: null,
                bbox: boundsOf(line),
                geometry: { type: 'LineString', coordinates: line },
            },
        });

    add(LEG.before, 'stage', from > 0 ? lineBetween(samples, 0, from) : []);
    add(LEG.after, 'stage', to < total ? lineBetween(samples, to, total) : []);
    add(LEG.chosen, 'stage', to > from ? lineBetween(samples, from, to) : []);

    // O que se segue por outro Caminho, a tracejado.
    add(LEG.further, 'optional', further ?? []);

    if (away) {
        // Sem caminho calculado, só a reta: mostra de que lado se vem.
        add(
            LEG.link,
            'optional',
            link ?? [
                [away.lon, away.lat],
                [entry.lon, entry.lat],
            ],
        );
    }

    return legs;
}

function boundsOf(line: LonLat[]): Bbox {
    const box: Bbox = [Infinity, Infinity, -Infinity, -Infinity];

    for (const [lon, lat] of line) {
        box[0] = Math.min(box[0], lon);
        box[1] = Math.min(box[1], lat);
        box[2] = Math.max(box[2], lon);
        box[3] = Math.max(box[3], lat);
    }

    return box;
}
