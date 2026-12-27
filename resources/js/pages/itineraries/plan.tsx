import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    BedDouble,
    Bell,
    CalendarDays,
    Check,
    ExternalLink,
    Flag,
    MapPin,
    Milestone,
    Phone,
    Plus,
    Trash2,
    X,
} from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import { toast } from 'sonner';
import ItineraryController from '@/actions/App/Http/Controllers/ItineraryController';
import ItineraryPlanController from '@/actions/App/Http/Controllers/ItineraryPlanController';
import InputError from '@/components/input-error';
import { selectClass } from '@/components/itinerary-settings-fields';
import { LegsMap } from '@/components/legs-map';
import { ResizableMapFrame } from '@/components/resizable-map-frame';
import { AddStages, RemoveStage } from '@/components/route-stages';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDistance, formatElevation } from '@/lib/format';
import { poiGroups, stageDate } from '@/lib/itinerary';
import { readMapLink } from '@/lib/map-link';
import {
    addDays,
    bookingLabel,
    kindFor,
    shortDate,
    stopColor,
    stopKinds,
    webUrl,
} from '@/lib/stops';
import { cn } from '@/lib/utils';
import { edit, index, plan, show } from '@/routes/itineraries';
import { edit as editStages } from '@/routes/itineraries/stages';
import { create as proposePoi, show as showPoi } from '@/routes/pois';
import type {
    ItineraryLeg,
    ItineraryStop,
    ItinerarySummary,
    NearbyPlace,
    PoiGroup,
    StopKind,
} from '@/types';

type Props = {
    itinerary: ItinerarySummary & { legs: ItineraryLeg[] };
    /** Dia aberto: é dele que são os sítios em `nearby`. */
    day: number;
    nearby: NearbyPlace[];
    stops: ItineraryStop[];
    /** AAAA-MM-DD, em Portugal. */
    today: string;
    canEdit: boolean;
};

type Point = { lat: number; lon: number };

const SHOWN = 25;
/** Mais longe do que isto (m) do fim do dia, sugere-se acabar o dia onde se dorme. */
const FAR_FROM_END_M = 1000;

/** Dormir, comer e visitar: o plano de cada dia da rota. */
export default function ItineraryPlan({
    itinerary,
    day,
    nearby,
    stops,
    today,
    canEdit,
}: Props) {
    const { legs } = itinerary;
    const leg = legs.find((l) => l.day === day) ?? legs[0];
    const [group, setGroup] = useState<PoiGroup>('dormir');
    const [focus, setFocus] = useState<string | null>(null);
    const [own, setOwn] = useState<{ point: Point | null } | null>(null);
    /** Sítio já no plano a que se está a marcar o local no mapa. */
    const [locatingId, setLocatingId] = useState<number | null>(null);
    const locating = stops.find((s) => s.id === locatingId) ?? null;
    const mapRef = useRef<HTMLDivElement>(null);
    const [loadingDay, setLoadingDay] = useState<number | null>(null);
    /** Etapas que se estão a ver no mapa, por juntar. */
    const [adding, setAdding] = useState<ItineraryLeg | null>(null);
    const mapLegs = useMemo(
        () => (adding ? [...legs, adding] : legs),
        [legs, adding],
    );

    const dayStops = stops.filter((s) => s.leg_id === leg.id);
    const loose = stops.filter((s) => s.leg_id === null);
    const places = nearby.filter((p) => p.group === group);
    const todo = stops.filter((s) => s.booking === 'todo').length;
    const withoutBed = legs.filter(
        (l) => !stops.some((s) => s.kind === 'sleep' && s.leg_id === l.id),
    ).length;

    const openDay = (next: number) => {
        if (next === day) {
            return;
        }

        router.get(
            plan.url(itinerary.slug),
            { dia: next },
            {
                only: ['day', 'nearby'],
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onStart: () => setLoadingDay(next),
                onSuccess: () => {
                    setFocus(null);
                    setOwn(null);
                    setLocatingId(null);
                },
                onFinish: () => setLoadingDay(null),
            },
        );
    };

    const add = (place: NearbyPlace) =>
        router.post(
            ItineraryPlanController.store.url(itinerary.slug),
            {
                leg_id: leg.id,
                kind: kindFor(place.group).kind,
                ...(place.poi_id
                    ? { poi_id: place.poi_id }
                    : { name: place.name, lat: place.lat, lon: place.lon }),
            },
            {
                only: ['stops', 'errors'],
                preserveScroll: true,
                preserveState: true,
            },
        );

    const startLocating = (stop: ItineraryStop) => {
        setOwn(null);
        setLocatingId(stop.id);
        // No telemóvel o mapa está noutra parte da página.
        mapRef.current?.scrollIntoView({ block: 'nearest' });
    };

    const locate = (stop: ItineraryStop, point: Point) =>
        router.patch(
            ItineraryPlanController.update.url({
                itinerary: itinerary.slug,
                stop: stop.id,
            }),
            point,
            {
                only: ['stops', 'errors'],
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => setLocatingId(null),
                onError: () => toast.error('Não consegui guardar o local.'),
            },
        );

    const isChosen = (place: NearbyPlace) =>
        dayStops.some((s) =>
            place.poi_id
                ? s.poi?.id === place.poi_id
                : s.poi === null && s.name === place.name,
        );

    // Primeiro as sugestões e por cima o que já está escolhido.
    const dots = [
        ...places.map((place) => ({ place, stop: null })),
        ...stops
            .filter((s) => s.lat !== null)
            .map((stop) => ({ place: null, stop })),
    ];

    return (
        <>
            <Head title={`Dormir, comer e visitar · ${itinerary.name}`} />

            <div className="flex flex-col gap-4 p-4">
                <header className="flex flex-wrap items-start gap-3">
                    <div className="min-w-0 flex-1">
                        <h1 className="font-display text-2xl leading-tight font-bold">
                            {itinerary.name}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {legs.length} {legs.length === 1 ? 'dia' : 'dias'}
                            {itinerary.starts_on &&
                                ` a partir de ${shortDate(itinerary.starts_on)}`}
                            {' · '}
                            {withoutBed === 0
                                ? 'tens onde dormir todos os dias'
                                : `falta escolher onde dormir em ${withoutBed} ${withoutBed === 1 ? 'dia' : 'dias'}`}
                            {todo > 0 && ` · ${todo} por reservar`}
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {canEdit && (
                            <>
                                <Button variant="outline" size="sm" asChild>
                                    <Link href={editStages(itinerary.slug)}>
                                        <BedDouble /> Ajustar etapas
                                    </Link>
                                </Button>
                                <Button variant="outline" size="sm" asChild>
                                    <Link href={edit(itinerary.slug)}>
                                        <Milestone /> Tracks e feed
                                    </Link>
                                </Button>
                            </>
                        )}
                        <Button variant="outline" size="sm" asChild>
                            <a
                                href={ItineraryPlanController.calendar.url(
                                    itinerary.slug,
                                )}
                                title="Noites e lembretes, para o calendário do telemóvel"
                            >
                                <CalendarDays /> Calendário
                            </a>
                        </Button>
                        <Button size="sm" asChild>
                            <Link href={show(itinerary.slug)}>Ver rota</Link>
                        </Button>
                    </div>
                </header>

                {canEdit && !itinerary.starts_on && (
                    <StartDate itinerary={itinerary} />
                )}

                <div className="flex flex-col gap-4 lg:flex-row lg:items-start">
                    <ol className="order-2 flex flex-col gap-2 lg:order-1 lg:w-md lg:shrink-0">
                        {legs.map((l) => {
                            const mine = stops.filter((s) => s.leg_id === l.id);
                            const open = l.id === leg.id;

                            return (
                                <li
                                    key={l.id}
                                    className={cn(
                                        'rounded-2xl border-2 bg-card',
                                        open
                                            ? 'border-forest'
                                            : 'border-border',
                                    )}
                                >
                                    <button
                                        type="button"
                                        aria-expanded={open}
                                        onClick={() => openDay(l.day ?? 1)}
                                        className={cn(
                                            'flex w-full items-center gap-3 px-4 py-3 text-left',
                                            loadingDay === l.day &&
                                                'opacity-60',
                                        )}
                                    >
                                        <span className="flex size-9 shrink-0 items-center justify-center rounded-full bg-accent text-sm font-bold">
                                            {l.day}
                                        </span>
                                        <span className="min-w-0 flex-1">
                                            <span className="block font-semibold">
                                                {l.name}
                                            </span>
                                            <span className="block text-sm text-muted-foreground">
                                                {itinerary.starts_on &&
                                                    `${stageDate(itinerary.starts_on, l.day ?? 1)} · `}
                                                {formatDistance(
                                                    l.track.distance_m,
                                                )}{' '}
                                                · ↑{' '}
                                                {formatElevation(
                                                    l.track.elevation_gain_m,
                                                )}
                                            </span>
                                        </span>
                                        <DayDots stops={mine} />
                                    </button>
                                    {open && (
                                        <div className="flex flex-col gap-3 px-3 pb-3">
                                            {mine.length === 0 && (
                                                <p className="px-1 text-sm text-muted-foreground">
                                                    {canEdit
                                                        ? 'Ainda nada escolhido para este dia. Escolhe na lista em baixo ou no mapa.'
                                                        : 'Ainda nada escolhido para este dia.'}
                                                </p>
                                            )}
                                            {stopKinds.map(({ kind }) =>
                                                mine
                                                    .filter(
                                                        (s) => s.kind === kind,
                                                    )
                                                    .map((stop) => (
                                                        <StopCard
                                                            key={stop.id}
                                                            slug={
                                                                itinerary.slug
                                                            }
                                                            stop={stop}
                                                            date={
                                                                itinerary.starts_on
                                                                    ? addDays(
                                                                          itinerary.starts_on,
                                                                          (l.day ??
                                                                              1) -
                                                                              1,
                                                                      )
                                                                    : null
                                                            }
                                                            today={today}
                                                            isLastDay={
                                                                l.day ===
                                                                legs.length
                                                            }
                                                            canEdit={canEdit}
                                                            focused={
                                                                focus ===
                                                                `s${stop.id}`
                                                            }
                                                            locating={
                                                                locatingId ===
                                                                stop.id
                                                            }
                                                            onLocate={() =>
                                                                startLocating(
                                                                    stop,
                                                                )
                                                            }
                                                        />
                                                    )),
                                            )}
                                            {canEdit &&
                                                (own ? (
                                                    <OwnPlaceForm
                                                        slug={itinerary.slug}
                                                        legId={l.id}
                                                        point={own.point}
                                                        onPoint={(point) =>
                                                            setOwn({ point })
                                                        }
                                                        onClose={() =>
                                                            setOwn(null)
                                                        }
                                                    />
                                                ) : (
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        size="sm"
                                                        className="self-start"
                                                        onClick={() => {
                                                            setLocatingId(null);
                                                            setOwn({
                                                                point: null,
                                                            });
                                                        }}
                                                    >
                                                        <Plus /> Juntar um sítio
                                                        meu
                                                    </Button>
                                                ))}
                                            <NearbyList
                                                key={`${l.id}-${group}`}
                                                places={places}
                                                group={group}
                                                counts={nearby}
                                                legM={l.track.distance_m}
                                                focus={focus}
                                                canEdit={canEdit}
                                                isChosen={isChosen}
                                                onGroup={(g) => {
                                                    setGroup(g);
                                                    setFocus(null);
                                                }}
                                                onAdd={add}
                                            />
                                            {canEdit && (
                                                <RemoveStage
                                                    slug={itinerary.slug}
                                                    stages={legs}
                                                    leg={l}
                                                />
                                            )}
                                        </div>
                                    )}
                                </li>
                            );
                        })}
                        {canEdit && (
                            <li>
                                <AddStages
                                    onPreview={setAdding}
                                    slug={itinerary.slug}
                                    stages={legs}
                                />
                            </li>
                        )}
                        {loose.length > 0 && (
                            <li className="flex flex-col gap-3 rounded-2xl border-2 border-dashed p-3">
                                <p className="text-sm font-semibold">Sem dia</p>
                                {loose.map((stop) => (
                                    <StopCard
                                        key={stop.id}
                                        slug={itinerary.slug}
                                        stop={stop}
                                        date={null}
                                        today={today}
                                        isLastDay
                                        canEdit={canEdit}
                                        focused={false}
                                        locating={locatingId === stop.id}
                                        onLocate={() => startLocating(stop)}
                                    />
                                ))}
                            </li>
                        )}
                    </ol>

                    <div
                        ref={mapRef}
                        className="order-1 flex min-w-0 flex-1 flex-col gap-2 lg:sticky lg:top-4 lg:order-2"
                    >
                        <ResizableMapFrame
                            storageKey="plan"
                            defaultHeight="max(300px, 70vh)"
                        >
                            <LegsMap
                                legs={mapLegs}
                                selectedId={leg.id}
                                focusSelected={adding === null}
                                entries={dots.map(({ place, stop }, i) => ({
                                    id: i,
                                    lat: place?.lat ?? stop!.lat,
                                    lon: place?.lon ?? stop!.lon,
                                    color: place
                                        ? poiGroups.find(
                                              (g) => g.key === place.group,
                                          )!.color
                                        : stopColor(stop!.kind),
                                    look: stop ? 'chosen' : 'small',
                                }))}
                                draftPoint={
                                    own?.point ??
                                    places.find((p) => p.key === focus) ??
                                    null
                                }
                                // A marcar um sítio meu, um clique num ponto também conta como local.
                                onSelectEntry={
                                    own || locating
                                        ? undefined
                                        : (i) => {
                                              const { place, stop } = dots[i];

                                              if (place) {
                                                  setFocus(place.key);
                                              } else if (stop) {
                                                  const stopDay = legs.find(
                                                      (l) =>
                                                          l.id === stop.leg_id,
                                                  )?.day;
                                                  openDay(stopDay ?? day);
                                                  setFocus(`s${stop.id}`);
                                              }
                                          }
                                }
                                onMapClick={
                                    locating
                                        ? (point) => locate(locating, point)
                                        : own
                                          ? (point) => setOwn({ point })
                                          : undefined
                                }
                                className="h-full overflow-hidden rounded-xl border"
                            />
                        </ResizableMapFrame>
                        <p className="text-sm text-muted-foreground">
                            {locating
                                ? `Carrega no mapa onde fica "${locating.name}".`
                                : own
                                  ? 'Carrega no mapa para marcar onde fica o teu sítio.'
                                  : 'Os pontos pequenos são sugestões perto do trilho; os grandes, com contorno amarelo, são os teus.'}
                        </p>
                    </div>
                </div>
            </div>
        </>
    );
}

ItineraryPlan.layout = (props: Props) => ({
    breadcrumbs: [
        { title: 'Rotas', href: index() },
        { title: props.itinerary.name, href: show(props.itinerary.slug) },
        { title: 'Dormir, comer e visitar', href: '#' },
    ],
});

/** Sem data não há noites nem "um mês antes": pede-se logo no topo. */
function StartDate({ itinerary }: { itinerary: ItinerarySummary }) {
    const [date, setDate] = useState('');

    return (
        <form
            className="flex flex-wrap items-center gap-2 rounded-xl border border-caminho bg-caminho/10 p-3 text-sm"
            onSubmit={(e) => {
                e.preventDefault();
                router.patch(
                    ItineraryController.update.url(itinerary.slug),
                    {
                        name: itinerary.name,
                        description: itinerary.description,
                        activity_type: itinerary.activity_type,
                        visibility: itinerary.visibility,
                        starts_on: date,
                    },
                    { preserveScroll: true },
                );
            }}
        >
            <label htmlFor="starts_on">
                Quando partes? Com a data, dizemos-te o dia de cada noite.
            </label>
            <Input
                id="starts_on"
                type="date"
                required
                className="w-auto bg-card"
                value={date}
                onChange={(e) => setDate(e.target.value)}
            />
            <Button size="sm">Guardar data</Button>
        </form>
    );
}

function DayDots({ stops }: { stops: ItineraryStop[] }) {
    return (
        <span className="flex shrink-0 gap-1">
            {stopKinds.map(({ kind, title, color }) => {
                const mine = stops.filter((s) => s.kind === kind);

                return (
                    <span
                        key={kind}
                        role="img"
                        aria-label={`${title}: ${mine.length}`}
                        title={`${title}: ${mine.length}`}
                        className="size-3 rounded-full border-2"
                        style={{
                            borderColor: color,
                            background: mine.length > 0 ? color : 'transparent',
                        }}
                    />
                );
            })}
        </span>
    );
}

function StopCard({
    slug,
    stop,
    date,
    today,
    isLastDay,
    canEdit,
    focused,
    locating,
    onLocate,
}: {
    slug: string;
    stop: ItineraryStop;
    /** Dia da paragem, se a rota tiver data. */
    date: string | null;
    today: string;
    isLastDay: boolean;
    canEdit: boolean;
    focused: boolean;
    locating: boolean;
    onLocate: () => void;
}) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [busy, setBusy] = useState(false);
    const [failed, setFailed] = useState(false);
    const params = { itinerary: slug, stop: stop.id };
    const website = webUrl(stop.poi?.website ?? null);
    const kind = stopKinds.find((k) => k.kind === stop.kind)!;
    const presets = date
        ? (
              [
                  ['1 semana antes', 7],
                  ['1 mês antes', 30],
                  ['3 meses antes', 90],
              ] as const
          )
              .map(([label, days]) => ({ label, on: addDays(date, -days) }))
              .filter(({ on }) => on >= today)
        : [];
    const offEnd =
        stop.kind === 'sleep' &&
        !isLastDay &&
        ((stop.to_end_m ?? 0) > FAR_FROM_END_M ||
            (stop.away_m ?? 0) > FAR_FROM_END_M);

    const options = {
        preserveScroll: true,
        preserveState: true,
        onStart: () => {
            setBusy(true);
            setFailed(false);
        },
        onError: () => setFailed(true),
        onFinish: () => setBusy(false),
    };
    const patch = (data: Record<string, string | null>) =>
        router.patch(ItineraryPlanController.update.url(params), data, {
            ...options,
            only: ['stops', 'errors'],
        });

    return (
        <div
            className={cn(
                'flex flex-col gap-2 rounded-xl border bg-background p-3 text-sm',
                focused && 'ring-2 ring-caminho',
            )}
        >
            <div className="flex items-start gap-2">
                <span
                    className="mt-1.5 size-2.5 shrink-0 rounded-full"
                    style={{ background: kind.color }}
                />
                <div className="min-w-0 flex-1">
                    <p className="text-xs text-muted-foreground">
                        {kind.title}
                        {stop.poi && ` · ${stop.poi.category}`}
                        {stop.at_m !== null &&
                            ` · km ${(stop.at_m / 1000).toFixed(1).replace('.', ',')}`}
                    </p>
                    <p className="font-semibold">
                        {stop.poi ? (
                            <Link
                                href={showPoi(stop.poi.id)}
                                className="hover:underline"
                            >
                                {stop.name}
                            </Link>
                        ) : (
                            stop.name
                        )}
                    </p>
                </div>
                {canEdit ? (
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        disabled={busy}
                        aria-label={`Tirar ${stop.name} do plano`}
                        onClick={() =>
                            router.delete(
                                ItineraryPlanController.destroy.url(params),
                                { ...options, only: ['stops'] },
                            )
                        }
                    >
                        <Trash2 />
                    </Button>
                ) : (
                    <span className="text-xs text-muted-foreground">
                        {bookingLabel(stop)}
                    </span>
                )}
            </div>

            {canEdit && stop.poi === null && (
                <div
                    className={cn(
                        'flex flex-wrap items-center gap-2',
                        stop.lat === null && 'rounded-lg bg-caminho/10 p-2',
                    )}
                >
                    {stop.lat === null && (
                        <span className="flex-1">
                            Sem local: não aparece no mapa nem vai para o
                            aparelho.
                        </span>
                    )}
                    <Button
                        type="button"
                        size="sm"
                        variant={stop.lat === null ? 'default' : 'outline'}
                        aria-pressed={locating}
                        onClick={onLocate}
                    >
                        <MapPin />{' '}
                        {locating
                            ? 'Carrega no mapa'
                            : stop.lat === null
                              ? 'Marcar no mapa'
                              : 'Mudar local'}
                    </Button>
                </div>
            )}

            {(stop.poi?.phone || website) && (
                <div className="flex flex-wrap gap-x-4 gap-y-1">
                    {stop.poi?.phone && (
                        <a
                            href={`tel:${stop.poi.phone.replace(/[^\d+]/g, '')}`}
                            className="flex min-h-8 items-center gap-1.5 font-semibold text-forest hover:underline"
                        >
                            <Phone className="size-4" /> {stop.poi.phone}
                        </a>
                    )}
                    {website && (
                        <a
                            href={website}
                            target="_blank"
                            rel="noreferrer noopener"
                            className="flex min-h-8 items-center gap-1.5 font-semibold text-forest hover:underline"
                        >
                            <ExternalLink className="size-4" /> Site
                        </a>
                    )}
                </div>
            )}

            {canEdit && offEnd && (
                <div className="flex flex-wrap items-center gap-2 rounded-lg bg-caminho/10 p-2">
                    <span className="flex-1">
                        {(stop.to_end_m ?? 0) > FAR_FROM_END_M
                            ? `Fica ${formatDistance(stop.to_end_m!)} antes do fim deste dia.`
                            : 'Não fica onde este dia acaba.'}
                    </span>
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        disabled={busy}
                        onClick={() =>
                            router.post(
                                ItineraryPlanController.endDay.url(params),
                                {},
                                options,
                            )
                        }
                    >
                        <Flag /> Acabar o dia aqui
                    </Button>
                </div>
            )}

            {canEdit && (
                <>
                    <div
                        className="flex flex-wrap gap-1"
                        role="group"
                        aria-label="Reserva"
                    >
                        {(
                            [
                                ['todo', 'Por reservar'],
                                ['done', 'Reservado'],
                                [null, 'Não precisa'],
                            ] as const
                        ).map(([value, label]) => (
                            <button
                                key={label}
                                type="button"
                                aria-pressed={stop.booking === value}
                                disabled={busy}
                                onClick={() => patch({ booking: value })}
                                className={cn(
                                    'flex min-h-9 items-center gap-1 rounded-full border px-3 text-xs font-semibold',
                                    stop.booking === value
                                        ? value === 'todo'
                                            ? 'border-variant bg-variant text-white'
                                            : 'border-forest bg-forest text-white'
                                        : 'bg-card text-muted-foreground',
                                )}
                            >
                                {value === 'done' && stop.booking === value && (
                                    <Check className="size-3.5" />
                                )}
                                {label}
                            </button>
                        ))}
                    </div>

                    {stop.booking === 'todo' && (
                        <div className="flex flex-col gap-1.5 rounded-lg bg-card p-2">
                            <label
                                htmlFor={`remind-${stop.id}`}
                                className="flex items-center gap-1.5 text-xs font-semibold"
                            >
                                <Bell className="size-3.5" /> Lembrar-me de
                                reservar em
                            </label>
                            <div className="flex items-center gap-1">
                                <Input
                                    id={`remind-${stop.id}`}
                                    key={stop.remind_on ?? 'none'}
                                    type="date"
                                    min={today}
                                    defaultValue={stop.remind_on ?? ''}
                                    className="w-auto"
                                    onBlur={(e) =>
                                        e.target.value !==
                                            (stop.remind_on ?? '') &&
                                        patch({
                                            remind_on: e.target.value || null,
                                        })
                                    }
                                />
                                {stop.remind_on && (
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        aria-label="Tirar o lembrete"
                                        onClick={() =>
                                            patch({ remind_on: null })
                                        }
                                    >
                                        <X />
                                    </Button>
                                )}
                            </div>
                            {presets.length > 0 && (
                                <div className="flex flex-wrap gap-1">
                                    {presets.map(({ label, on }) => (
                                        <button
                                            key={label}
                                            type="button"
                                            disabled={busy}
                                            aria-pressed={stop.remind_on === on}
                                            onClick={() =>
                                                patch({ remind_on: on })
                                            }
                                            className={cn(
                                                'min-h-8 rounded-full border px-2.5 text-xs',
                                                stop.remind_on === on &&
                                                    'border-forest font-semibold text-forest',
                                            )}
                                        >
                                            {label}
                                        </button>
                                    ))}
                                </div>
                            )}
                            {stop.remind_on && (
                                <p className="text-xs text-muted-foreground">
                                    Avisamos-te nos Avisos do james. Para o
                                    telemóvel tocar, descarrega o Calendário.
                                </p>
                            )}
                        </div>
                    )}

                    <textarea
                        key={`note-${stop.note ?? ''}`}
                        aria-label="Nota"
                        rows={1}
                        maxLength={2000}
                        defaultValue={stop.note ?? ''}
                        placeholder="Nota: preço, hora de chegada, código da reserva…"
                        className="w-full rounded-md border border-input bg-card px-3 py-2 text-sm"
                        onBlur={(e) =>
                            e.target.value.trim() !== (stop.note ?? '') &&
                            patch({ note: e.target.value.trim() || null })
                        }
                    />
                    {failed && (
                        <InputError message={Object.values(errors)[0]} />
                    )}
                </>
            )}
            {!canEdit && stop.note && (
                <p className="whitespace-pre-line">{stop.note}</p>
            )}
        </div>
    );
}

function OwnPlaceForm({
    slug,
    legId,
    point,
    onPoint,
    onClose,
}: {
    slug: string;
    legId: number;
    point: Point | null;
    onPoint: (point: Point) => void;
    onClose: () => void;
}) {
    const [name, setName] = useState('');
    const [kind, setKind] = useState<StopKind>('sleep');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [link, setLink] = useState<'reading' | 'no-place' | 'failed' | null>(
        null,
    );

    /** Um link do Google Maps colado no nome: tira de lá o nome e o local. */
    const readLink = (url: string) => {
        setName('');
        setLink('reading');
        readMapLink(url)
            .then((place) => {
                setName(place.name ?? '');
                setKind('visit');

                if (place.lat !== null && place.lon !== null) {
                    onPoint({ lat: place.lat, lon: place.lon });
                    setLink(null);
                } else {
                    setLink('no-place');
                }
            })
            .catch(() => setLink('failed'));
    };

    return (
        <form
            className="flex flex-col gap-2 rounded-xl border-2 border-forest/30 p-3 text-sm"
            onSubmit={(e) => {
                e.preventDefault();
                router.post(
                    ItineraryPlanController.store.url(slug),
                    { leg_id: legId, kind, name, ...point },
                    {
                        only: ['stops', 'errors'],
                        preserveScroll: true,
                        preserveState: true,
                        onError: setErrors,
                        onSuccess: onClose,
                    },
                );
            }}
        >
            <div className="flex items-center justify-between">
                <span className="font-semibold">Juntar um sítio meu</span>
                <button
                    type="button"
                    aria-label="Cancelar"
                    onClick={onClose}
                    className="flex size-9 items-center justify-center text-muted-foreground"
                >
                    <X className="size-4" />
                </button>
            </div>
            <Input
                aria-label="Nome do sítio"
                placeholder={
                    link === 'reading'
                        ? 'A ler o link…'
                        : 'Nome, ou um link do Google Maps'
                }
                required
                value={name}
                onChange={(e) => {
                    const url = e.target.value.match(/https:\/\/\S+/)?.[0];

                    if (url) {
                        readLink(url);
                    } else {
                        setName(e.target.value);
                    }
                }}
            />
            {link === 'failed' && (
                <InputError message="Não consegui ler esse link. Escreve o nome e marca o local no mapa." />
            )}
            <InputError message={errors.name} />
            <select
                aria-label="Para quê"
                className={selectClass}
                value={kind}
                onChange={(e) => setKind(e.target.value as StopKind)}
            >
                {stopKinds.map((k) => (
                    <option key={k.kind} value={k.kind}>
                        {k.title}
                    </option>
                ))}
            </select>
            <p className="flex items-center gap-1.5 text-muted-foreground">
                <MapPin className="size-4" />
                {point
                    ? 'Local marcado no mapa. Carrega noutro ponto para o mudar.'
                    : link === 'no-place'
                      ? 'O link não diz o local exato: carrega no mapa para o marcar.'
                      : 'Carrega no mapa para marcar o local. Sem ele, o sítio não aparece no mapa nem vai para o aparelho.'}
            </p>
            <Button size="sm" className="self-start">
                {point ? 'Juntar ao dia' : 'Juntar sem local'}
            </Button>
            <p className="text-xs text-muted-foreground">
                Só fica no teu plano. Se achas que serve a todos,{' '}
                <Link
                    href={proposePoi()}
                    className="font-semibold text-forest hover:underline"
                >
                    propõe-no à comunidade
                </Link>
                .
            </p>
        </form>
    );
}

function NearbyList({
    places,
    group,
    counts,
    legM,
    focus,
    canEdit,
    isChosen,
    onGroup,
    onAdd,
}: {
    places: NearbyPlace[];
    group: PoiGroup;
    counts: NearbyPlace[];
    legM: number;
    focus: string | null;
    canEdit: boolean;
    isChosen: (place: NearbyPlace) => boolean;
    onGroup: (group: PoiGroup) => void;
    onAdd: (place: NearbyPlace) => void;
}) {
    const [search, setSearch] = useState('');
    const [all, setAll] = useState(false);
    const focused = useRef<HTMLLIElement>(null);

    // Escolhido no mapa: traz a linha à vista.
    useEffect(() => {
        focused.current?.scrollIntoView({ block: 'nearest' });
    }, [focus]);

    const sorted = useMemo(() => {
        const text = search.trim().toLowerCase();
        const matching = places.filter((p) =>
            `${p.name} ${p.category}`.toLowerCase().includes(text),
        );

        // Dorme-se onde o dia acaba; o resto vai por ordem de passagem.
        return group === 'dormir'
            ? [...matching].sort((a, b) => b.at_m - a.at_m)
            : matching;
    }, [places, search, group]);
    const shown = all
        ? sorted
        : sorted.filter((p, i) => i < SHOWN || p.key === focus);

    return (
        <section className="flex flex-col gap-2 border-t pt-3">
            <h2 className="text-sm font-semibold">Perto do trilho</h2>
            <div className="flex flex-wrap gap-1" role="group">
                {poiGroups.map((g) => (
                    <button
                        key={g.key}
                        type="button"
                        aria-pressed={g.key === group}
                        onClick={() => onGroup(g.key)}
                        className={cn(
                            'flex min-h-9 items-center gap-1.5 rounded-full border px-3 text-xs font-semibold',
                            g.key === group
                                ? 'text-white'
                                : 'bg-card text-muted-foreground',
                        )}
                        style={
                            g.key === group
                                ? { background: g.color, borderColor: g.color }
                                : undefined
                        }
                    >
                        {g.label}
                        <span className="font-normal">
                            {counts.filter((p) => p.group === g.key).length}
                        </span>
                    </button>
                ))}
            </div>
            {places.length > 8 && (
                <Input
                    type="search"
                    aria-label="Procurar nesta lista"
                    placeholder="Procurar nesta lista"
                    value={search}
                    onChange={(e) => setSearch(e.target.value)}
                />
            )}
            {sorted.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    {search
                        ? 'Nada com esse nome perto deste dia.'
                        : 'Não conhecemos nenhum sítio destes a menos de 1 km deste dia. Podes juntar um teu.'}
                </p>
            ) : (
                <ul className="flex flex-col">
                    {shown.map((place) => (
                        <li
                            key={place.key}
                            ref={place.key === focus ? focused : undefined}
                            className={cn(
                                'flex items-center gap-2 rounded-lg px-2 py-1.5 text-sm',
                                place.key === focus &&
                                    'bg-caminho/20 ring-1 ring-caminho',
                            )}
                        >
                            <span className="min-w-0 flex-1">
                                <span className="block truncate font-medium">
                                    {place.poi_id ? (
                                        <Link
                                            href={showPoi(place.poi_id)}
                                            className="hover:underline"
                                        >
                                            {place.name}
                                        </Link>
                                    ) : (
                                        place.name
                                    )}
                                </span>
                                <span className="block truncate text-xs text-muted-foreground">
                                    {place.category} ·{' '}
                                    {where(place, group, legM)}
                                    {place.away_m > 200 &&
                                        `, a ${formatDistance(place.away_m)} do trilho`}
                                    {place.stamps && ' · carimba'}
                                    {place.pending && ' · proposta tua'}
                                </span>
                            </span>
                            {canEdit &&
                                (isChosen(place) ? (
                                    <span className="flex items-center gap-1 px-2 text-xs font-semibold text-forest">
                                        <Check className="size-4" /> No plano
                                    </span>
                                ) : (
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        aria-label={`${kindFor(group).action}: ${place.name}`}
                                        onClick={() => onAdd(place)}
                                    >
                                        {group === 'servicos'
                                            ? 'Parar aqui'
                                            : kindFor(group).action}
                                    </Button>
                                ))}
                        </li>
                    ))}
                </ul>
            )}
            {shown.length < sorted.length && (
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    onClick={() => setAll(true)}
                >
                    Mostrar todos ({sorted.length})
                </Button>
            )}
        </section>
    );
}

function where(place: NearbyPlace, group: PoiGroup, legM: number): string {
    const left = legM - place.at_m;

    if (group === 'dormir') {
        return left < 300
            ? 'no fim do dia'
            : `${formatDistance(left)} antes do fim`;
    }

    return `km ${(place.at_m / 1000).toFixed(1).replace('.', ',')}`;
}
