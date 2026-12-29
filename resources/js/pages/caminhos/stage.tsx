import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, Download } from 'lucide-react';
import { useState } from 'react';
import { CaminhoAlerts, CaminhoHighlights } from '@/components/caminho-points';
import { ElevationProfile } from '@/components/elevation-profile';
import { LegsMap } from '@/components/legs-map';
import { ResizableMapFrame } from '@/components/resizable-map-frame';
import { Button } from '@/components/ui/button';
import { CAMINHOS_TITLE } from '@/lib/caminhos';
import { formatDistance, formatElevation } from '@/lib/format';
import { estimateTimes, legColors } from '@/lib/itinerary';
import { cn } from '@/lib/utils';
import { index, show, stage as stageRoute } from '@/routes/caminhos';
import { show as showPoi } from '@/routes/pois';
import { download } from '@/routes/tracks';
import type {
    CaminhoPoint,
    CaminhoSummary,
    ItineraryLeg,
    StageService,
    TravelMode,
} from '@/types';

type Props = {
    caminho: CaminhoSummary;
    mode: TravelMode;
    stage: ItineraryLeg;
    previous: string | null;
    next: string | null;
    points: CaminhoPoint[];
    services: StageService[];
};

const serviceGroups: {
    key: string;
    label: string;
    slugs: string[];
    bikeOnly?: boolean;
}[] = [
    {
        key: 'dormir',
        label: 'Dormir',
        slugs: ['albergue', 'alojamento', 'parque-campismo'],
    },
    {
        key: 'comer',
        label: 'Comer',
        slugs: ['restaurante', 'cafe', 'mercearia'],
    },
    { key: 'agua', label: 'Água', slugs: ['agua'] },
    { key: 'carimbar', label: 'Carimbar', slugs: ['carimbo'] },
    { key: 'saude', label: 'Saúde', slugs: ['farmacia', 'saude'] },
    { key: 'multibanco', label: 'Multibanco', slugs: ['multibanco'] },
    {
        key: 'oficina',
        label: 'Oficinas',
        slugs: ['oficina-bicicletas'],
        bikeOnly: true,
    },
];

export default function CaminhoStage({
    caminho,
    mode,
    stage,
    previous,
    next,
    points,
    services,
}: Props) {
    const day = stage.day ?? 1;
    const current = caminho.modes.find((m) => m.mode === mode);
    const query = { query: { modo: current?.param } };
    const { track } = stage;
    const times = estimateTimes(track.distance_m, track.elevation_gain_m);
    const alerts = points.filter((p) => p.kind === 'alert');
    const highlights = points.filter((p) => p.kind === 'highlight');

    return (
        <>
            <Head title={`${stage.name} · ${caminho.name}`} />

            <div className="flex flex-col gap-8 p-4 md:p-6">
                <header className="flex flex-col gap-4">
                    <div>
                        <p className="text-muted-foreground">
                            Etapa {day} de {current?.stages} ·{' '}
                            {current?.label.toLowerCase()}
                        </p>
                        <h1 className="font-display text-3xl leading-tight font-bold md:text-4xl">
                            {stage.name}
                        </h1>
                        <p className="mt-1 text-lg">
                            {formatDistance(track.distance_m)} · ↑{' '}
                            {formatElevation(track.elevation_gain_m)} · ↓{' '}
                            {formatElevation(track.elevation_loss_m)} · cerca de{' '}
                            {mode === 'foot' ? times.walk : times.bike}, sem
                            paragens
                        </p>
                    </div>
                    <div>
                        <Button variant="outline" asChild>
                            <a href={download.url(track.id)}>
                                <Download /> GPX desta etapa
                            </a>
                        </Button>
                    </div>
                </header>

                {alerts.length > 0 && (
                    <section className="max-w-3xl">
                        <CaminhoAlerts points={alerts} />
                    </section>
                )}

                <section className="flex flex-col gap-4">
                    <ResizableMapFrame
                        storageKey="caminho-etapa"
                        defaultHeight="24rem"
                        className="overflow-hidden rounded-xl border"
                    >
                        <LegsMap
                            legs={[stage]}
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
                    {track.geometry && (
                        <div className="rounded-2xl bg-card p-4">
                            <ElevationProfile geometry={track.geometry} />
                        </div>
                    )}
                </section>

                <Services
                    services={services}
                    mode={mode}
                    stamps={caminho.kind === 'santiago'}
                />

                {highlights.length > 0 && (
                    <section>
                        <h2 className="mb-3 font-display text-2xl font-bold">
                            O que ver nesta etapa
                        </h2>
                        <CaminhoHighlights points={highlights} />
                    </section>
                )}

                <nav className="flex flex-wrap justify-between gap-3 border-t pt-4">
                    {previous ? (
                        <Link
                            href={stageRoute([caminho.slug, day - 1], query)}
                            className="flex items-center gap-2 font-semibold"
                        >
                            <ArrowLeft className="size-4 shrink-0" /> {previous}
                        </Link>
                    ) : (
                        <span />
                    )}
                    {next && (
                        <Link
                            href={stageRoute([caminho.slug, day + 1], query)}
                            className="flex items-center gap-2 text-right font-semibold"
                        >
                            {next} <ArrowRight className="size-4 shrink-0" />
                        </Link>
                    )}
                </nav>
            </div>
        </>
    );
}

CaminhoStage.layout = (props: Props) => ({
    breadcrumbs: [
        { title: CAMINHOS_TITLE, href: index() },
        { title: props.caminho.name, href: show(props.caminho.slug) },
        {
            title: `Etapa ${props.stage.day}`,
            href: stageRoute([props.caminho.slug, props.stage.day ?? 1]),
        },
    ],
});

function Services({
    services,
    mode,
    stamps,
}: {
    services: StageService[];
    mode: TravelMode;
    /** Com os sítios que carimbam a credencial: só nos Caminhos de Santiago. */
    stamps: boolean;
}) {
    const [group, setGroup] = useState('dormir');
    const groups = serviceGroups
        .filter((g) => !g.bikeOnly || mode === 'bike')
        .filter((g) => stamps || g.key !== 'carimbar')
        .map((g) => ({
            ...g,
            items: services.filter(
                (s) =>
                    g.slugs.includes(s.category_slug) ||
                    (g.key === 'carimbar' && s.stamps),
            ),
        }));
    const active = groups.find((g) => g.key === group) ?? groups[0];

    return (
        <section>
            <h2 className="font-display text-2xl font-bold">Serviços</h2>
            <p className="mb-3 text-sm text-muted-foreground">
                Por ordem de passagem, a menos de 500 m do traçado. Confirma o
                horário antes de contares com um sítio.
            </p>
            <div className="mb-3 flex flex-wrap gap-2">
                {groups.map((g) => (
                    <button
                        key={g.key}
                        type="button"
                        aria-pressed={g.key === active.key}
                        onClick={() => setGroup(g.key)}
                        className={cn(
                            'min-h-10 rounded-full border px-4 text-sm font-semibold',
                            g.key === active.key
                                ? 'border-forest bg-forest text-white'
                                : 'bg-card',
                        )}
                    >
                        {g.label} ({g.items.length})
                    </button>
                ))}
            </div>
            {active.items.length === 0 ? (
                <p className="rounded-2xl bg-card p-5 text-muted-foreground">
                    Não conhecemos nenhum nesta etapa.
                </p>
            ) : (
                <ol className="max-h-96 divide-y overflow-y-auto rounded-2xl border bg-card">
                    {active.items.map((s) => (
                        <li key={s.id}>
                            <Link
                                href={showPoi(s.id)}
                                className="flex items-center gap-4 px-4 py-3 hover:bg-muted"
                            >
                                <span className="w-16 shrink-0 text-sm font-bold tabular-nums">
                                    {formatDistance(s.at_m)}
                                </span>
                                <span className="min-w-0 flex-1">
                                    <span className="block truncate font-semibold">
                                        {s.name}
                                    </span>
                                    <span className="block text-sm text-muted-foreground">
                                        {s.category}
                                        {s.away_m >= 50 &&
                                            ` · a ${formatDistance(s.away_m)} do traçado`}
                                        {s.stamps && ' · carimba a credencial'}
                                    </span>
                                </span>
                            </Link>
                        </li>
                    ))}
                </ol>
            )}
        </section>
    );
}
