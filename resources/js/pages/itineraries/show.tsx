import { Head, Link, router, usePage } from '@inertiajs/react';
import { CalendarDays, Download, LogOut, Pencil, Users } from 'lucide-react';
import { useMemo, useState } from 'react';
import { ResizableMapFrame } from '@/components/resizable-map-frame';
import { RouteCrew } from '@/components/route-crew';
import { AddStages, RemoveStage } from '@/components/route-stages';
import { ElevationProfile } from '@/components/elevation-profile';
import { FeedComposer } from '@/components/feed-composer';
import { FeedEntry } from '@/components/feed-entry';
import ItinerarySharingController from '@/actions/App/Http/Controllers/ItinerarySharingController';
import RatingController from '@/actions/App/Http/Controllers/RatingController';
import { DayStops } from '@/components/day-stops';
import { ItinerarySharingPanel } from '@/components/itinerary-sharing';
import { LegsMap } from '@/components/legs-map';
import { PlacesPanel, placeDistance } from '@/components/places-panel';
import { RatingsSection } from '@/components/ratings-section';
import { SendToDevice } from '@/components/send-to-device';
import { SealButton } from '@/components/seal-button';
import SealController from '@/actions/App/Http/Controllers/SealController';
import { Button } from '@/components/ui/button';
import { usePlaceFinder } from '@/hooks/use-place-finder';
import type { ListedPlace } from '@/hooks/use-place-finder';
import { formatDistance, formatElevation } from '@/lib/format';
import {
    entryStyles,
    estimateTimes,
    legColors,
    poiGroups,
    stageDate,
} from '@/lib/itinerary';
import { stopKinds } from '@/lib/stops';
import { cn } from '@/lib/utils';
import { download, edit, index, plan, show } from '@/routes/itineraries';
import { course } from '@/routes/itineraries/legs';
import {
    nearby as nearbyPlaces,
    search as searchPlaces,
} from '@/routes/itineraries/legs/places';
import {
    destroy as removeStop,
    store as storeStop,
} from '@/routes/itineraries/stops';
import { index as poisIndex, show as showPoi } from '@/routes/pois';
import type {
    CrewMember,
    Itinerary,
    ItineraryLeg,
    ItinerarySharing,
    ItineraryStop,
    MemberRole,
    PoiCategoryOption,
    RatingSummary,
    SealSummary,
} from '@/types';

type Props = {
    itinerary: Itinerary;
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
};

type Point = { lat: number; lon: number };

type Tab = 'etapas' | 'feed';

const membershipText: Record<MemberRole, string> = {
    companion: 'Fazes esta rota: confirmas quando começas e escreves no feed.',
    editor: 'Acompanhas esta rota: vês e escreves no feed.',
    viewer: 'Acompanhas esta rota: vês a rota e o feed.',
};

export default function ItineraryShow({
    itinerary,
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
}: Props) {
    const { auth } = usePage().props;
    const [tab, setTab] = useState<Tab>('etapas');
    const [draftPoint, setDraftPoint] = useState<Point | null>(null);
    const [selectedId, setSelectedId] = useState<number | null>(
        itinerary.legs[0]?.id ?? null,
    );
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
    // Para quem acompanha, só quando há mais do que o dono por começar.
    const showCrew =
        crew !== null &&
        ((canStart && totals.stages > 0) ||
            crew.length > 1 ||
            crew.some((m) => m.started_at !== null));
    const tabs: { key: Tab; label: string }[] = [
        { key: 'etapas', label: 'Etapas' },
        {
            key: 'feed',
            label: itinerary.feed_hidden
                ? 'Feed'
                : `Feed (${itinerary.entries.length})`,
        },
    ];

    return (
        <>
            <Head title={itinerary.name} />

            {/* Cabeçalho a toda a largura. Por baixo, em ecrã largo: trilhos à esquerda e mapa fixo à direita; em ecrã estreito: mapa e depois trilhos. */}
            <div className="flex flex-col gap-5 p-4">
                <header className="flex flex-col gap-4">
                    <div className="flex flex-col gap-3">
                        <div className="min-w-0">
                            <div className="text-xs font-bold tracking-wider text-[#8a6400] uppercase">
                                {itinerary.activity_label} ·{' '}
                                {totals.stages > 1
                                    ? `rota de ${totals.stages} dias`
                                    : 'rota'}
                            </div>
                            <h1 className="mt-1 font-display text-4xl leading-tight font-bold">
                                {itinerary.name}
                            </h1>
                            {itinerary.user && (
                                <p className="mt-1 text-muted-foreground">
                                    por {itinerary.user.name}
                                </p>
                            )}
                            {itinerary.description && (
                                <p className="mt-2 whitespace-pre-line">
                                    {itinerary.description}
                                </p>
                            )}
                        </div>
                        <div className="flex flex-wrap items-center gap-2">
                            <SealButton
                                size="lg"
                                seals={seals}
                                canSeal={canSeal}
                                url={SealController.itinerary.url(
                                    itinerary.slug,
                                )}
                                seed={itinerary.id}
                                reason={
                                    auth.user
                                        ? undefined
                                        : 'Entra para carimbar esta rota.'
                                }
                            />
                            {canEdit && (
                                <Button asChild>
                                    <Link href={edit(itinerary.slug)}>
                                        <Pencil /> Planear / editar
                                    </Link>
                                </Button>
                            )}
                            {stops !== null && totals.stages > 0 && (
                                <Button variant="outline" asChild>
                                    <Link href={plan(itinerary.slug)}>
                                        <CalendarDays /> Dormir, comer e visitar
                                    </Link>
                                </Button>
                            )}
                            <SendToDevice
                                courses={itinerary.legs.map((leg) => ({
                                    key: leg.id,
                                    label: `${leg.label}: ${leg.name}`,
                                    places: placesOn(
                                        leg.id,
                                        stops ?? [],
                                        itinerary.entries,
                                    ),
                                    url: (format) =>
                                        course.url([
                                            itinerary.slug,
                                            leg.id,
                                            format,
                                        ]),
                                }))}
                                initial={selectedId}
                                isPublic={itinerary.visibility === 'public'}
                                addPlaces={
                                    canEdit
                                        ? {
                                              href: plan.url(itinerary.slug),
                                              text: 'Juntar sítios onde comer, dormir ou parar',
                                          }
                                        : undefined
                                }
                            />
                            {itinerary.legs.length > 0 && (
                                <Button variant="outline" asChild>
                                    <a
                                        href={download.url(itinerary.slug)}
                                        title="Um track por dia e por variante"
                                    >
                                        <Download /> Descarregar GPX
                                    </a>
                                </Button>
                            )}
                        </div>
                    </div>

                    <dl className="grid grid-cols-2 gap-2 sm:grid-cols-4">
                        {[
                            ['Distância', formatDistance(totals.distance_m)],
                            ['Etapas', String(totals.stages)],
                            [
                                'Subida total',
                                formatElevation(totals.elevation_gain_m),
                            ],
                            totals.optional > 0
                                ? ['Variantes', String(totals.optional)]
                                : [
                                      'Média por dia',
                                      formatDistance(
                                          totals.stages > 0
                                              ? totals.distance_m /
                                                    totals.stages
                                              : 0,
                                      ),
                                  ],
                        ].map(([label, value]) => (
                            <div
                                key={label}
                                className="rounded-2xl bg-card px-3 py-2"
                            >
                                <dt className="text-xs text-muted-foreground">
                                    {label}
                                </dt>
                                <dd className="font-display text-lg font-bold">
                                    {value}
                                </dd>
                            </div>
                        ))}
                    </dl>
                </header>

                <div className="flex flex-col gap-5 lg:flex-row lg:items-start">
                    <main className="order-2 flex min-w-0 flex-col gap-5 lg:order-1 lg:w-88 lg:shrink-0 xl:w-md">
                        {crew && auth.user && showCrew && (
                            <RouteCrew
                                slug={itinerary.slug}
                                crew={crew}
                                userId={auth.user.id}
                                canStart={canStart && totals.stages > 0}
                            />
                        )}

                        {(listed.length > 0 ||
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
                                                  storeStop.url(itinerary.slug),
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
                                                      only: ['stops', 'errors'],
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

                        <div role="tablist" className="flex gap-1 border-b">
                            {tabs.map((t) => (
                                <button
                                    key={t.key}
                                    role="tab"
                                    type="button"
                                    aria-selected={tab === t.key}
                                    onClick={() => setTab(t.key)}
                                    className={cn(
                                        '-mb-px min-h-11 border-b-[3px] px-3.5 font-semibold',
                                        tab === t.key
                                            ? 'border-forest text-forest'
                                            : 'border-transparent text-muted-foreground',
                                    )}
                                >
                                    {t.label}
                                </button>
                            ))}
                        </div>

                        {tab === 'etapas' &&
                            (itinerary.legs.length === 0 ? (
                                <p className="rounded-2xl bg-card p-6 text-muted-foreground">
                                    Esta rota ainda não tem tracks.
                                </p>
                            ) : (
                                <ol className="flex flex-col gap-2">
                                    {stages.map((stage) => (
                                        <li
                                            key={stage.id}
                                            className="flex flex-col gap-2"
                                        >
                                            <StageButton
                                                leg={stage}
                                                startsOn={itinerary.starts_on}
                                                selected={
                                                    stage.id === selectedId
                                                }
                                                onClick={() =>
                                                    setSelectedId(stage.id)
                                                }
                                            />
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
                                            nota, POI ou foto.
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
                                        Ainda não há notas, POIs ou fotos nesta
                                        rota.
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

                        {membership && (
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

                        {sharing && (
                            <ItinerarySharingPanel
                                itinerary={itinerary}
                                sharing={sharing}
                            />
                        )}

                        <div className="mt-6">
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
                        </div>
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
        { title: 'Rotas', href: index() },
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
                name: entry.title ?? entry.poi?.name ?? 'POI',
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

/** Sítios com local, do plano e do feed, que vão no ficheiro deste dia. */
function placesOn(
    legId: number,
    stops: ItineraryStop[],
    entries: Itinerary['entries'],
): number {
    const planned = stops.filter((s) => s.leg_id === legId && s.lat !== null);
    const known = new Set(planned.map((s) => s.poi?.id).filter(Boolean));

    return (
        planned.length +
        entries.filter(
            (e) =>
                e.type === 'poi' &&
                e.leg_id === legId &&
                e.lat !== null &&
                !(e.poi && known.has(e.poi.id)),
        ).length
    );
}

function StageButton({
    leg,
    startsOn = null,
    selected,
    onClick,
}: {
    leg: ItineraryLeg;
    startsOn?: string | null;
    selected: boolean;
    onClick: () => void;
}) {
    const optional = leg.kind === 'optional';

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
                POIs aprovados a menos de 500 m do track.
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
