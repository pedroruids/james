import { Head, Link, router, usePage } from '@inertiajs/react';
import { Download, LogOut, Pencil, Users } from 'lucide-react';
import { useState } from 'react';
import { ResizableMapFrame } from '@/components/resizable-map-frame';
import { ElevationProfile } from '@/components/elevation-profile';
import { FeedComposer } from '@/components/feed-composer';
import { FeedEntry } from '@/components/feed-entry';
import ItinerarySharingController from '@/actions/App/Http/Controllers/ItinerarySharingController';
import RatingController from '@/actions/App/Http/Controllers/RatingController';
import { ItinerarySharingPanel } from '@/components/itinerary-sharing';
import { LegsMap } from '@/components/legs-map';
import { RatingsSection } from '@/components/ratings-section';
import { SealButton } from '@/components/seal-button';
import SealController from '@/actions/App/Http/Controllers/SealController';
import { Button } from '@/components/ui/button';
import { formatDistance, formatElevation } from '@/lib/format';
import { estimateTimes, legColors, poiGroups } from '@/lib/itinerary';
import { cn } from '@/lib/utils';
import { download, edit, index, show } from '@/routes/itineraries';
import { index as poisIndex } from '@/routes/pois';
import type {
    Itinerary,
    ItineraryLeg,
    ItinerarySharing,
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
};

type Point = { lat: number; lon: number };

type Tab = 'etapas' | 'feed';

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

    const { totals } = itinerary;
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

            <div className="flex flex-col">
                <ResizableMapFrame
                    storageKey="itinerary"
                    defaultHeight="18rem"
                    className="border-b"
                >
                    <LegsMap
                        legs={itinerary.legs}
                        selectedId={selectedId}
                        entries={itinerary.entries}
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

                <div className="mx-auto flex w-full max-w-6xl flex-col gap-6 p-4 md:p-6 lg:flex-row">
                    <main className="flex min-w-0 flex-1 flex-col gap-5">
                        <div>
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
                                <p className="mt-3 whitespace-pre-line">
                                    {itinerary.description}
                                </p>
                            )}
                            <div className="mt-4">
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
                            </div>
                        </div>

                        <dl className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                            {[
                                [
                                    'Distância',
                                    formatDistance(totals.distance_m),
                                ],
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
                                    className="rounded-2xl bg-card p-4"
                                >
                                    <dt className="text-xs text-muted-foreground">
                                        {label}
                                    </dt>
                                    <dd className="font-display text-2xl font-bold">
                                        {value}
                                    </dd>
                                </div>
                            ))}
                        </dl>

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
                                                selected={
                                                    stage.id === selectedId
                                                }
                                                onClick={() =>
                                                    setSelectedId(stage.id)
                                                }
                                            />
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

                    <aside className="flex flex-col gap-4 lg:w-80 lg:shrink-0">
                        <div className="flex flex-col gap-2 rounded-2xl bg-card p-4">
                            {canEdit && (
                                <Button asChild size="lg">
                                    <Link href={edit(itinerary.slug)}>
                                        <Pencil /> Planear / editar
                                    </Link>
                                </Button>
                            )}
                            <Button
                                variant="outline"
                                asChild
                                disabled={itinerary.legs.length === 0}
                            >
                                <a href={download.url(itinerary.slug)}>
                                    <Download /> Descarregar GPX
                                </a>
                            </Button>
                            <p className="text-xs text-muted-foreground">
                                O GPX tem um track por dia e por variante.
                            </p>
                        </div>

                        {membership && (
                            <div className="flex flex-col gap-2 rounded-2xl bg-card p-4 text-sm">
                                <p className="flex items-center gap-2">
                                    <Users className="size-4 text-forest" />
                                    {membership.role === 'editor'
                                        ? 'Foste convidado: vês a rota e escreves no feed.'
                                        : 'Foste convidado: vês a rota e o feed.'}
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

                        {selected && (
                            <SelectedLegCard
                                itinerary={itinerary}
                                leg={selected}
                            />
                        )}
                    </aside>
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

function StageButton({
    leg,
    selected,
    onClick,
}: {
    leg: ItineraryLeg;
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
        <div className="flex flex-col gap-3 rounded-2xl bg-card p-4">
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
                <ElevationProfile geometry={leg.track.geometry} />
            )}

            <div className="text-sm text-muted-foreground">
                À volta do caminho:
            </div>
            <div className="grid grid-cols-2 gap-2">
                {poiGroups.map((group) => (
                    <div
                        key={group.key}
                        className="flex flex-col rounded-lg bg-background px-3 py-2"
                    >
                        <span className="flex items-center gap-1.5 text-sm text-muted-foreground">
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
