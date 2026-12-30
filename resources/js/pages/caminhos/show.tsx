import { Head, Link } from '@inertiajs/react';
import { ArrowRight, Download } from 'lucide-react';
import { useState } from 'react';
import {
    CaminhoAlerts,
    CaminhoHighlights,
    CaminhoTexts,
} from '@/components/caminho-points';
import { LegsMap } from '@/components/legs-map';
import { ModeSwitch } from '@/components/mode-switch';
import { ResizableMapFrame } from '@/components/resizable-map-frame';
import { Button } from '@/components/ui/button';
import { Climate } from '@/components/weather/climate';
import { CAMINHOS_TITLE, doCaminho } from '@/lib/caminhos';
import { formatDistance, formatElevation } from '@/lib/format';
import { estimateTimes, legColors } from '@/lib/itinerary';
import { cn } from '@/lib/utils';
import { index, show, stage, start } from '@/routes/caminhos';
import { download } from '@/routes/itineraries';
import type {
    CaminhoPoint,
    CaminhoSummary,
    CaminhoText,
    ClimatePlace,
    Itinerary,
    TravelMode,
} from '@/types';

type Props = {
    caminho: CaminhoSummary;
    mode: TravelMode;
    plan: Pick<Itinerary, 'slug' | 'totals' | 'legs'>;
    points: CaminhoPoint[];
    story: CaminhoText[];
    guide: CaminhoText[];
    /** Vazio enquanto não se calcula. */
    climate: ClimatePlace[];
};

export default function CaminhoShow({
    caminho,
    mode,
    plan,
    points,
    story,
    guide,
    climate,
}: Props) {
    const [hovered, setHovered] = useState<number | null>(null);
    const current = caminho.modes.find((m) => m.mode === mode);
    const query = { query: { modo: current?.param } };
    const alerts = points.filter((p) => p.kind === 'alert');
    const highlights = points.filter((p) => p.kind === 'highlight');
    const { totals } = plan;

    const facts = [
        ['Distância', formatDistance(totals.distance_m)],
        ['Etapas', String(totals.stages)],
        ['Média por dia', formatDistance(totals.distance_m / totals.stages)],
        ['Subida total', formatElevation(totals.elevation_gain_m)],
        ['Melhor época', caminho.best_season ?? '—'],
        caminho.kind === 'gr'
            ? [
                  'Como se faz',
                  caminho.modes.length > 1
                      ? 'A pé ou de bicicleta'
                      : (caminho.modes[0]?.label ?? '—'),
              ]
            : [
                  'Compostela',
                  current?.compostela
                      ? 'Sim, desde o início'
                      : current?.compostela_km
                        ? `Não chega aos ${current.compostela_km} km`
                        : 'Não se aplica',
              ],
    ];

    return (
        <>
            <Head title={caminho.name} />

            <div className="flex flex-col gap-8 p-4 md:p-6">
                <header className="flex flex-col gap-4">
                    <div className="max-w-3xl">
                        <p className="text-muted-foreground">
                            {caminho.starts_at} → {caminho.ends_at}
                        </p>
                        <h1 className="font-display text-4xl leading-tight font-bold">
                            {caminho.name}
                        </h1>
                        <p className="mt-2 text-lg">{caminho.summary}</p>
                    </div>
                    <div className="flex flex-wrap items-center gap-3">
                        <ModeSwitch
                            mode={mode}
                            only={caminho.modes.map((m) => m.mode)}
                            href={(modo) =>
                                show.url(caminho.slug, { query: { modo } })
                            }
                        />
                        <Button size="lg" asChild>
                            <Link href={start(caminho.slug, query)}>
                                {doCaminho(caminho)} <ArrowRight />
                            </Link>
                        </Button>
                        <Button variant="outline" size="lg" asChild>
                            <a href={download.url(plan.slug)}>
                                <Download /> Descarregar GPX
                            </a>
                        </Button>
                    </div>
                    <dl className="grid grid-cols-2 gap-2 sm:grid-cols-3 xl:grid-cols-6">
                        {facts.map(([label, value]) => (
                            <div
                                key={label}
                                className="rounded-2xl bg-card px-4 py-3"
                            >
                                <dt className="text-xs text-muted-foreground">
                                    {label}
                                </dt>
                                <dd className="font-display text-lg leading-tight font-bold">
                                    {value}
                                </dd>
                            </div>
                        ))}
                    </dl>
                </header>

                <section className="flex flex-col gap-4 lg:flex-row lg:items-start">
                    <div className="order-2 lg:order-1 lg:w-96 lg:shrink-0 xl:w-md">
                        <h2 className="mb-3 font-display text-2xl font-bold">
                            Etapas
                        </h2>
                        <ol className="flex flex-col gap-2">
                            {plan.legs
                                .filter((leg) => leg.kind === 'stage')
                                .map((leg) => {
                                    const times = estimateTimes(
                                        leg.track.distance_m,
                                        leg.track.elevation_gain_m,
                                    );

                                    return (
                                        <li key={leg.id}>
                                            <Link
                                                href={stage(
                                                    [
                                                        caminho.slug,
                                                        leg.day ?? 1,
                                                    ],
                                                    query,
                                                )}
                                                onMouseEnter={() =>
                                                    setHovered(leg.id)
                                                }
                                                onMouseLeave={() =>
                                                    setHovered(null)
                                                }
                                                onFocus={() =>
                                                    setHovered(leg.id)
                                                }
                                                onBlur={() => setHovered(null)}
                                                className={cn(
                                                    'flex items-center gap-4 rounded-2xl border-2 bg-card px-4 py-3',
                                                    hovered === leg.id
                                                        ? 'border-forest'
                                                        : 'border-border',
                                                )}
                                            >
                                                <span className="flex size-9 shrink-0 items-center justify-center rounded-full bg-forest text-sm font-bold text-white">
                                                    {leg.day}
                                                </span>
                                                <span className="min-w-0">
                                                    <span className="block leading-tight font-semibold">
                                                        {leg.name}
                                                    </span>
                                                    <span className="block text-sm text-muted-foreground">
                                                        {formatDistance(
                                                            leg.track
                                                                .distance_m,
                                                        )}{' '}
                                                        · ↑{' '}
                                                        {formatElevation(
                                                            leg.track
                                                                .elevation_gain_m,
                                                        )}{' '}
                                                        ·{' '}
                                                        {mode === 'foot'
                                                            ? times.walk
                                                            : times.bike}
                                                    </span>
                                                </span>
                                            </Link>
                                        </li>
                                    );
                                })}
                        </ol>
                    </div>

                    <div className="order-1 min-w-0 lg:sticky lg:top-4 lg:order-2 lg:flex lg:h-[calc(100svh-2rem)] lg:max-h-[52rem] lg:flex-1 lg:flex-col">
                        <ResizableMapFrame
                            storageKey="caminho"
                            defaultHeight="20rem"
                            fillOnLarge
                            className="overflow-hidden rounded-xl border lg:min-h-0 lg:flex-1"
                        >
                            <LegsMap
                                legs={plan.legs}
                                highlightedId={hovered}
                                entries={points.map((p) => ({
                                    id: p.id,
                                    type: 'poi',
                                    lat: p.lat,
                                    lon: p.lon,
                                    color:
                                        p.kind === 'alert'
                                            ? legColors.selected
                                            : legColors.optional,
                                }))}
                                className="h-full w-full"
                            />
                        </ResizableMapFrame>
                    </div>
                </section>

                {alerts.length > 0 && (
                    <section className="max-w-3xl">
                        <h2 className="mb-3 font-display text-2xl font-bold">
                            Avisos
                        </h2>
                        <CaminhoAlerts points={alerts} showDay />
                    </section>
                )}

                {climate.length > 0 && (
                    <section>
                        <h2 className="mb-3 font-display text-2xl font-bold">
                            Quando ir
                        </h2>
                        <Climate places={climate} />
                    </section>
                )}

                <section>
                    <h2 className="mb-3 font-display text-2xl font-bold">
                        História
                    </h2>
                    <CaminhoTexts texts={story} />
                </section>

                <section>
                    <h2 className="mb-3 font-display text-2xl font-bold">
                        O que ver
                    </h2>
                    <CaminhoHighlights points={highlights} showDay />
                </section>

                <section>
                    <h2 className="mb-3 font-display text-2xl font-bold">
                        Antes de ir
                    </h2>
                    <CaminhoTexts texts={guide} />
                </section>

                <OsmCredit />
            </div>
        </>
    );
}

CaminhoShow.layout = (props: Props) => ({
    breadcrumbs: [
        { title: CAMINHOS_TITLE, href: index() },
        { title: props.caminho.name, href: show(props.caminho.slug) },
    ],
});

function OsmCredit() {
    return (
        <p className="text-xs text-muted-foreground">
            Traçado ©{' '}
            <a
                href="https://www.openstreetmap.org/copyright"
                target="_blank"
                rel="noreferrer"
                className="underline"
            >
                contribuidores do OpenStreetMap
            </a>
            , com licença ODbL. No terreno, segue sempre a sinalização.
        </p>
    );
}
