import { Head, Link, router, usePage } from '@inertiajs/react';
import { LogOut, Plus, Users } from 'lucide-react';
import { useMemo, useState } from 'react';
import { ResizableMapFrame } from '@/components/resizable-map-frame';
import { RouteCrew } from '@/components/route-crew';
import { RouteHeader } from '@/components/route-header';
import { AddStages, RemoveStage } from '@/components/route-stages';
import { ElevationProfile } from '@/components/elevation-profile';
import { FeedComposer } from '@/components/feed-composer';
import { FeedEntry } from '@/components/feed-entry';
import ItinerarySharingController from '@/actions/App/Http/Controllers/ItinerarySharingController';
import RatingController from '@/actions/App/Http/Controllers/RatingController';
import { BatteryBadge } from '@/components/battery-badge';
import { DayStops } from '@/components/day-stops';
import { ItinerarySharingPanel } from '@/components/itinerary-sharing';
import { LegsMap } from '@/components/legs-map';
import { PlacesPanel, placeDistance } from '@/components/places-panel';
import { RatingsSection } from '@/components/ratings-section';
import { SealButton } from '@/components/seal-button';
import SealController from '@/actions/App/Http/Controllers/SealController';
import { Button } from '@/components/ui/button';
import { DayWeather } from '@/components/weather/day-weather';
import { WeatherBadge } from '@/components/weather/weather-badge';
import { usePlaceFinder } from '@/hooks/use-place-finder';
import type { ListedPlace } from '@/hooks/use-place-finder';
import { useRouteWeather } from '@/hooks/use-weather';
import { batteryLevel, batteryShare } from '@/lib/ebike';
import { formatDistance, formatElevation } from '@/lib/format';
import {
    entryStyles,
    estimateTimes,
    legColors,
    poiGroups,
    stageDate,
} from '@/lib/itinerary';
import { readRouteTab } from '@/lib/route-tabs';
import { stopKinds } from '@/lib/stops';
import { cn } from '@/lib/utils';
import { longDate } from '@/lib/weather';
import { explore, library } from '@/routes';
import { edit, show, weather as routeWeather } from '@/routes/itineraries';
import {
    nearby as nearbyPlaces,
    search as searchPlaces,
} from '@/routes/itineraries/legs/places';
import { edit as editStages } from '@/routes/itineraries/stages';
import {
    destroy as removeStop,
    store as storeStop,
} from '@/routes/itineraries/stops';
import { index as poisIndex, show as showPoi } from '@/routes/pois';
import type {
    CrewMember,
    Ebike,
    Itinerary,
    ItineraryLeg,
    ItinerarySharing,
    ItineraryStop,
    MemberRole,
    PoiCategoryOption,
    RatingSummary,
    RouteHeaderInfo,
    SealSummary,
    StageWeather,
} from '@/types';

type Props = {
    itinerary: Itinerary;
    header: RouteHeaderInfo;
    canEdit: boolean;
    canPost: boolean;
    membership: { id: number; role: MemberRole } | null;
    sharing: ItinerarySharing | null;
    poiCategories: PoiCategoryOption[];
    ratings: RatingSummary;
    canRate: boolean;
    seals: SealSummary;
    canSeal: boolean;
    /** Só para o dono e os convidados. */
    stops: ItineraryStop[] | null;
    /** Quem faz a rota; só para o dono e os convidados. */
    crew: CrewMember[] | null;
    canStart: boolean;
    /** Só para o dono e os convidados. */
    ebike: Ebike | null;
};

type Point = { lat: number; lon: number };

const membershipText: Record<MemberRole, string> = {
    companion: 'Fazes esta rota: confirmas quando começas e escreves no feed.',
    editor: 'Acompanhas esta rota: vês e escreves no feed.',
    viewer: 'Acompanhas esta rota: vês a rota e o feed.',
};

export default function ItineraryShow({
    itinerary,
    header,
    canEdit,
    canPost,
    membership,
    sharing,
    poiCategories,
    ratings,
    canRate,
    seals,
    canSeal,
    stops,
    crew,
    canStart,
    ebike,
}: Props) {
    const { url, props } = usePage();
    const { auth } = props;
    const { tab, action } = readRouteTab(url);
    const [draftPoint, setDraftPoint] = useState<Point | null>(null);
    const [selectedId, setSelectedId] = useState<number | null>(() => {
        // Um aviso do tempo abre a rota no dia a que diz respeito.
        const day = Number(new URLSearchParams(url.split('?')[1]).get('dia'));

        return (itinerary.legs.find((l) => l.day === day) ?? itinerary.legs[0])
            ?.id;
    });
    const days = useRouteWeather(
        itinerary.starts_on || header.phase === 'started'
            ? routeWeather.url(itinerary.slug)
            : null,
    );
    const weatherOf = (legId: number) => days?.find((d) => d.leg_id === legId);
    const selected =
        itinerary.legs.find((leg) => leg.id === selectedId) ?? null;

    const stages = itinerary.legs.filter((leg) => leg.kind === 'stage');
    /** Etapas que se estão a ver no mapa, por juntar. */
    const [adding, setAdding] = useState<ItineraryLeg | null>(null);
    const mapLegs = useMemo(
        () => (adding ? [...itinerary.legs, adding] : itinerary.legs),
        [itinerary.legs, adding],
    );
    const optionalFor = (stageId: number | null) =>
        itinerary.legs.filter(
            (leg) =>
                leg.kind === 'optional' && leg.alternative_to_id === stageId,
        );
    const looseOptional = itinerary.legs.filter(
        (leg) =>
            leg.kind === 'optional' &&
            (leg.alternative_to_id === null ||
                !stages.some((s) => s.id === leg.alternative_to_id)),
    );

    const listed = useMemo(
        () => listPlaces(itinerary, stops, canEdit),
        [itinerary, stops, canEdit],
    );
    // Procura-se à volta do dia aberto; uma variante conta para o dia que substitui.
    const day =
        selected?.kind === 'optional'
            ? (selected.alternative_to_id ?? null)
            : (selected?.id ?? null);
    const finder = usePlaceFinder(
        listed,
        canEdit && selected
            ? {
                  key: selected.id,
                  nearbyUrl: nearbyPlaces.url([itinerary.slug, selected.id]),
                  searchUrl: searchPlaces.url([itinerary.slug, selected.id]),
              }
            : null,
    );
    const [west, south, east, north] = selected?.track.bbox ?? [
        -8.6, 41, -8.6, 41,
    ];

    const { totals } = itinerary;

    return (
        <>
            <Head title={itinerary.name} />

            {/* O cabeçalho é o mesmo em todas as partes da rota. Por baixo, em ecrã largo: a parte aberta à esquerda e o mapa fixo à direita; em ecrã estreito, primeiro o mapa. */}
            <div className="flex flex-col gap-5 p-4">
                <RouteHeader
                    itinerary={itinerary}
                    header={header}
                    tab={tab}
                    stops={stops}
                    selectedLegId={selectedId}
                >
                    {canSeal || seals.count > 0 ? (
                        <SealButton
                            size="lg"
                            seals={seals}
                            canSeal={canSeal}
                            url={SealController.itinerary.url(itinerary.slug)}
                            seed={itinerary.id}
                            reason={
                                auth.user
                                    ? undefined
                                    : 'Entra para carimbar esta rota.'
                            }
                        />
                    ) : null}
                </RouteHeader>

                <div className="flex flex-col gap-5 lg:flex-row lg:items-start">
                    <main className="order-2 flex min-w-0 flex-col gap-5 lg:order-1 lg:w-88 lg:shrink-0 xl:w-md">
                        {tab === 'percurso' && itinerary.description && (
                            <p className="whitespace-pre-line">
                                {itinerary.description}
                            </p>
                        )}

                        {tab === 'percurso' && canEdit && stages.length > 0 && (
                            <div className="flex items-center justify-between gap-2">
                                <span className="text-muted-foreground">
                                    Um dia por linha.
                                </span>
                                <Button variant="outline" asChild>
                                    <Link href={editStages(itinerary.slug)}>
                                        Ajustar etapas
                                    </Link>
                                </Button>
                            </div>
                        )}

                        {tab === 'percurso' &&
                            (itinerary.legs.length === 0 ? (
                                <div className="flex flex-col items-start gap-3 rounded-2xl bg-card p-6 text-muted-foreground">
                                    Esta rota ainda não tem trilhos.
                                    {canEdit && (
                                        <Button asChild>
                                            <Link href={edit(itinerary.slug)}>
                                                <Plus /> Juntar trilhos
                                            </Link>
                                        </Button>
                                    )}
                                </div>
                            ) : (
                                <ol className="flex flex-col gap-2">
                                    {stages.map((stage) => (
                                        <li
                                            key={stage.id}
                                            className="flex flex-col gap-2"
                                        >
                                            <StageButton
                                                leg={stage}
                                                ebike={ebike}
                                                startsOn={itinerary.starts_on}
                                                weather={weatherOf(stage.id)}
                                                selected={
                                                    stage.id === selectedId
                                                }
                                                onClick={() =>
                                                    setSelectedId(stage.id)
                                                }
                                            />
                                            {stage.id === selectedId && (
                                                <StageWeatherPanel
                                                    weather={weatherOf(
                                                        stage.id,
                                                    )}
                                                />
                                            )}
                                            {canEdit &&
                                                stage.id === selectedId && (
                                                    <RemoveStage
                                                        slug={itinerary.slug}
                                                        stages={stages}
                                                        leg={stage}
                                                        onRemoved={(leg) =>
                                                            setSelectedId(
                                                                leg.id,
                                                            )
                                                        }
                                                    />
                                                )}
                                            {stops && (
                                                <DayStops
                                                    slug={itinerary.slug}
                                                    leg={stage}
                                                    stops={stops}
                                                />
                                            )}
                                            {optionalFor(stage.id).map(
                                                (alt) => (
                                                    <div
                                                        key={alt.id}
                                                        className="ml-8"
                                                    >
                                                        <StageButton
                                                            leg={alt}
                                                            ebike={ebike}
                                                            selected={
                                                                alt.id ===
                                                                selectedId
                                                            }
                                                            onClick={() =>
                                                                setSelectedId(
                                                                    alt.id,
                                                                )
                                                            }
                                                        />
                                                    </div>
                                                ),
                                            )}
                                        </li>
                                    ))}
                                    {looseOptional.map((alt) => (
                                        <li key={alt.id}>
                                            <StageButton
                                                leg={alt}
                                                ebike={ebike}
                                                selected={alt.id === selectedId}
                                                onClick={() =>
                                                    setSelectedId(alt.id)
                                                }
                                            />
                                        </li>
                                    ))}
                                    {canEdit && stages.length > 0 && (
                                        <li>
                                            <AddStages
                                                onPreview={setAdding}
                                                slug={itinerary.slug}
                                                stages={stages}
                                            />
                                        </li>
                                    )}
                                </ol>
                            ))}

                        {tab === 'percurso' &&
                            (listed.length > 0 ||
                                (canEdit && selected !== null)) && (
                                <PlacesPanel
                                    listed={listed}
                                    finder={finder}
                                    near={{
                                        lat: (south + north) / 2,
                                        lon: (west + east) / 2,
                                    }}
                                    where={`do ${selected?.label ?? 'trilho'}`}
                                    empty="Junta cafés, fontes, miradouros ou sítios teus. Vão contigo no ficheiro para o aparelho."
                                    note={
                                        stops !== null
                                            ? 'Os sítios do plano só os veem tu e os convidados; os do feed, quem vê o feed.'
                                            : undefined
                                    }
                                    onAdd={
                                        canEdit && selected
                                            ? (place, onDone) =>
                                                  router.post(
                                                      storeStop.url(
                                                          itinerary.slug,
                                                      ),
                                                      {
                                                          ...place,
                                                          // Marcado à mão pode ser de outro dia: vai para o mais perto.
                                                          leg_id:
                                                              finder.mode ===
                                                              'search'
                                                                  ? day
                                                                  : null,
                                                      },
                                                      {
                                                          only: [
                                                              'stops',
                                                              'errors',
                                                          ],
                                                          preserveScroll: true,
                                                          preserveState: true,
                                                          onError: (errors) =>
                                                              onDone(
                                                                  Object.values(
                                                                      errors,
                                                                  )[0],
                                                              ),
                                                          onSuccess: () =>
                                                              onDone(null),
                                                      },
                                                  )
                                            : undefined
                                    }
                                />
                            )}

                        {tab === 'feed' && itinerary.feed_hidden && (
                            <p className="rounded-2xl bg-card p-6 text-muted-foreground">
                                O feed desta rota é só para quem foi convidado.
                            </p>
                        )}

                        {tab === 'feed' && !itinerary.feed_hidden && (
                            <div className="flex flex-col gap-3">
                                {canPost && (
                                    <>
                                        <p className="text-sm text-muted-foreground">
                                            Clica no mapa para marcar o local da
                                            nota, sítio ou foto.
                                        </p>
                                        <FeedComposer
                                            itinerary={itinerary}
                                            leg={selected}
                                            poiCategories={poiCategories}
                                            point={draftPoint}
                                            onClearPoint={() =>
                                                setDraftPoint(null)
                                            }
                                        />
                                    </>
                                )}
                                {itinerary.entries.length === 0 ? (
                                    <p className="rounded-2xl bg-card p-6 text-muted-foreground">
                                        Ainda não há notas, sítios ou fotos
                                        nesta rota.
                                    </p>
                                ) : (
                                    itinerary.entries.map((entry) => (
                                        <FeedEntry
                                            key={entry.id}
                                            entry={entry}
                                        />
                                    ))
                                )}
                            </div>
                        )}

                        {tab === 'pessoas' && crew && auth.user && (
                            <RouteCrew
                                key={action}
                                slug={itinerary.slug}
                                crew={crew}
                                userId={auth.user.id}
                                canStart={canStart && totals.stages > 0}
                                action={action}
                            />
                        )}

                        {tab === 'pessoas' && membership && (
                            <div className="flex flex-col gap-2 rounded-2xl bg-card p-4 text-sm">
                                <p className="flex items-center gap-2">
                                    <Users className="size-4 text-forest" />
                                    {membershipText[membership.role]}
                                </p>
                                <button
                                    type="button"
                                    onClick={() => {
                                        if (confirm('Sair desta rota?')) {
                                            router.delete(
                                                ItinerarySharingController.destroyMember.url(
                                                    [
                                                        itinerary.slug,
                                                        membership.id,
                                                    ],
                                                ),
                                            );
                                        }
                                    }}
                                    className="flex items-center gap-1 self-start text-xs text-muted-foreground underline"
                                >
                                    <LogOut className="size-3" /> Sair da rota
                                </button>
                            </div>
                        )}

                        {tab === 'pessoas' && sharing && (
                            <ItinerarySharingPanel
                                itinerary={itinerary}
                                sharing={sharing}
                            />
                        )}

                        {tab === 'percurso' && (
                            <RatingsSection
                                ratings={ratings}
                                canRate={canRate}
                                storeUrl={RatingController.rateItinerary.url(
                                    itinerary.slug,
                                )}
                                destroyUrl={RatingController.unrateItinerary.url(
                                    itinerary.slug,
                                )}
                                cannotRateReason={
                                    canEdit
                                        ? 'É a tua rota: as avaliações são de quem a faz.'
                                        : undefined
                                }
                            />
                        )}
                    </main>

                    <div className="contents lg:sticky lg:top-4 lg:order-2 lg:flex lg:h-[calc(100svh-2rem)] lg:min-w-0 lg:flex-1 lg:flex-col lg:gap-4">
                        <ResizableMapFrame
                            storageKey="itinerary"
                            defaultHeight="18rem"
                            fillOnLarge
                            className="order-1 overflow-hidden rounded-xl border lg:min-h-0 lg:flex-1"
                        >
                            <LegsMap
                                legs={mapLegs}
                                selectedId={selectedId}
                                entries={itinerary.entries}
                                places={finder.layer}
                                onSelectLeg={setSelectedId}
                                draftPoint={canPost ? draftPoint : null}
                                onMapClick={
                                    canPost && tab === 'feed'
                                        ? setDraftPoint
                                        : undefined
                                }
                                className="h-full w-full"
                            />
                        </ResizableMapFrame>

                        {selected && (
                            <SelectedLegCard
                                itinerary={itinerary}
                                leg={selected}
                            />
                        )}
                    </div>
                </div>
            </div>
        </>
    );
}

ItineraryShow.layout = (props: Props) => ({
    breadcrumbs: [
        props.header.has_people
            ? { title: 'Os meus', href: library({ query: { ver: 'rotas' } }) }
            : { title: 'Explorar', href: explore() },
        { title: props.itinerary.name, href: show(props.itinerary.slug) },
    ],
});

/** Os sítios do plano, pelos dias, e os POIs do feed. */
function listPlaces(
    itinerary: Itinerary,
    stops: ItineraryStop[] | null,
    canEdit: boolean,
): ListedPlace[] {
    const days = itinerary.legs.filter((leg) => leg.kind === 'stage');
    const planned = (stops ?? []).map((stop): ListedPlace => {
        const kind = stopKinds.find((k) => k.kind === stop.kind)!;
        const leg = days.find((l) => l.id === stop.leg_id);

        return {
            key: `s${stop.id}`,
            name: stop.name,
            detail: [
                stop.poi?.category ?? kind.title,
                placeDistance(stop.at_m, stop.away_m),
            ]
                .filter(Boolean)
                .join(' · '),
            color: kind.color,
            lat: stop.lat,
            lon: stop.lon,
            poiId: stop.poi?.id ?? null,
            section:
                leg === undefined
                    ? 'Sem dia'
                    : days.length > 1
                      ? leg.label
                      : undefined,
            href: stop.poi ? showPoi.url(stop.poi.id) : undefined,
            remove: canEdit
                ? () =>
                      router.delete(removeStop.url([itinerary.slug, stop.id]), {
                          only: ['stops'],
                          preserveScroll: true,
                          preserveState: true,
                      })
                : undefined,
        };
    });
    const known = new Set(planned.map((p) => p.poiId).filter(Boolean));

    return [
        ...planned,
        ...itinerary.entries
            .filter((e) => e.type === 'poi' && !(e.poi && known.has(e.poi.id)))
            .map((entry): ListedPlace => ({
                key: `e${entry.id}`,
                name: entry.title ?? entry.poi?.name ?? 'Sítio',
                detail: [entry.poi?.category, entry.leg_label]
                    .filter(Boolean)
                    .join(' · '),
                color: entryStyles.poi.fg,
                lat: entry.lat,
                lon: entry.lon,
                poiId: entry.poi?.id ?? null,
                section: 'Do feed',
                href: entry.poi ? showPoi.url(entry.poi.id) : undefined,
            })),
    ];
}

/** O tempo hora a hora no dia escolhido; aberto se houver avisos. */
function StageWeatherPanel({ weather }: { weather?: StageWeather }) {
    if (!weather || weather.status === 'past') {
        return null;
    }

    return (
        <details
            open={weather.alerts.length > 0}
            className="rounded-2xl border bg-card px-4 py-3"
        >
            <summary className="cursor-pointer font-semibold">
                O tempo, {longDate(weather.date)}
            </summary>
            <div className="mt-3">
                <DayWeather weather={weather} />
            </div>
        </details>
    );
}

function StageButton({
    leg,
    ebike,
    startsOn = null,
    weather,
    selected,
    onClick,
}: {
    leg: ItineraryLeg;
    ebike: Ebike | null;
    startsOn?: string | null;
    weather?: StageWeather;
    selected: boolean;
    onClick: () => void;
}) {
    const optional = leg.kind === 'optional';
    const share = ebike
        ? batteryShare(ebike, leg.track.distance_m, leg.track.elevation_gain_m)
        : null;

    return (
        <button
            type="button"
            onClick={onClick}
            aria-pressed={selected}
            className={cn(
                'flex w-full items-center gap-3.5 rounded-2xl border-2 bg-card px-4 py-3 text-left',
                optional && 'border-dashed',
                selected ? 'border-forest' : 'border-border',
            )}
        >
            <span
                className="flex size-9 shrink-0 items-center justify-center rounded-full text-sm font-bold"
                style={
                    selected
                        ? { background: legColors.selected, color: '#17211b' }
                        : optional
                          ? { background: '#f8e6da', color: legColors.optional }
                          : { background: '#eef1ea', color: '#17211b' }
                }
            >
                {optional ? 'V' : leg.day}
            </span>
            <span className="min-w-0 flex-1">
                <span className="block font-semibold">{leg.name}</span>
                <span className="block text-sm text-muted-foreground">
                    {leg.label}
                    {startsOn &&
                        leg.day !== null &&
                        `, ${stageDate(startsOn, leg.day)}`}
                    {leg.alternative_to_label &&
                        ` · alternativa ao ${leg.alternative_to_label}`}{' '}
                    · ↑ {formatElevation(leg.track.elevation_gain_m)}
                </span>
                <WeatherBadge weather={weather} />
                {share !== null && batteryLevel(share) !== 'ok' && (
                    <BatteryBadge share={share} />
                )}
            </span>
            <span className="shrink-0 font-display text-lg font-bold">
                {formatDistance(leg.track.distance_m)}
            </span>
        </button>
    );
}

function SelectedLegCard({
    itinerary,
    leg,
}: {
    itinerary: Itinerary;
    leg: ItineraryLeg;
}) {
    const counts = itinerary.poi_groups[leg.id] ?? {};
    const bbox = leg.track.bbox;
    const center = bbox
        ? {
              lat: ((bbox[1] + bbox[3]) / 2).toFixed(5),
              lon: ((bbox[0] + bbox[2]) / 2).toFixed(5),
          }
        : null;
    const times = estimateTimes(
        leg.track.distance_m,
        leg.track.elevation_gain_m,
    );

    return (
        <div className="order-3 flex flex-col gap-2 rounded-2xl bg-card p-4 lg:shrink-0">
            <div className="text-xs font-bold tracking-wide text-muted-foreground uppercase">
                {leg.label}
            </div>
            <div className="font-display text-xl leading-tight font-bold">
                {leg.name}
            </div>
            <div className="text-sm text-muted-foreground">
                {formatDistance(leg.track.distance_m)} · ↑{' '}
                {formatElevation(leg.track.elevation_gain_m)} · a pé{' '}
                {times.walk} · de bicicleta {times.bike}
            </div>

            {leg.track.geometry && (
                <ElevationProfile
                    geometry={leg.track.geometry}
                    chartClassName="lg:h-24"
                />
            )}

            <div className="text-sm text-muted-foreground lg:hidden">
                À volta do caminho:
            </div>
            <div className="grid grid-cols-2 gap-2 lg:grid-cols-4">
                {poiGroups.map((group) => (
                    <div
                        key={group.key}
                        className="flex min-w-0 flex-col rounded-lg bg-background px-3 py-2 lg:px-2 xl:px-3"
                    >
                        <span className="flex items-center gap-1.5 text-sm text-muted-foreground lg:text-xs xl:text-sm">
                            <span
                                className="size-2.5 shrink-0 rounded-full"
                                style={{ background: group.color }}
                            />
                            {group.label}
                        </span>
                        <span className="font-display text-xl font-bold">
                            {counts[group.key] ?? 0}
                        </span>
                    </div>
                ))}
            </div>
            <p className="text-xs text-muted-foreground">
                Sítios a menos de 500 m do trilho.
                {center && (
                    <>
                        {' '}
                        <Link
                            href={poisIndex({ query: center })}
                            className="font-semibold text-forest hover:underline"
                        >
                            Ver no mapa
                        </Link>
                    </>
                )}
            </p>
        </div>
    );
}
