import { Form, Head, Link, router, usePage } from '@inertiajs/react';
import {
    ArrowDown,
    ArrowUp,
    Download,
    Eye,
    MapPin,
    Merge,
    PenLine,
    Plus,
    Scissors,
    Settings,
    Trash2,
    X,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import ItineraryController from '@/actions/App/Http/Controllers/ItineraryController';
import ItineraryEntryController from '@/actions/App/Http/Controllers/ItineraryEntryController';
import ItineraryLegController from '@/actions/App/Http/Controllers/ItineraryLegController';
import TrackEditorController from '@/actions/App/Http/Controllers/TrackEditorController';
import { ResizableMapFrame } from '@/components/resizable-map-frame';
import { FeedEntry } from '@/components/feed-entry';
import InputError from '@/components/input-error';
import {
    ItinerarySettingsFields,
    selectClass,
} from '@/components/itinerary-settings-fields';
import { LegStats } from '@/components/leg-stats';
import { LegsMap } from '@/components/legs-map';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { formatDistance, formatElevation } from '@/lib/format';
import { entryStyles, legColors } from '@/lib/itinerary';
import { cn } from '@/lib/utils';
import { download, index, show } from '@/routes/itineraries';
import type {
    EntryType,
    Itinerary,
    ItineraryLeg,
    PoiCategoryOption,
    ReusableTrack,
    SelectOption,
} from '@/types';

type Props = {
    itinerary: Itinerary;
    activityTypes: SelectOption[];
    poiCategories: PoiCategoryOption[];
    availableTracks: ReusableTrack[];
    maxUploadKb: number;
};

type Point = { lat: number; lon: number };

export default function ItineraryPlanner({
    itinerary,
    activityTypes,
    poiCategories,
    availableTracks,
    maxUploadKb,
}: Props) {
    const [selectedId, setSelectedId] = useState<number | null>(
        itinerary.legs[0]?.id ?? null,
    );
    const [adding, setAdding] = useState(itinerary.legs.length === 0);
    const [showSettings, setShowSettings] = useState(false);
    const [draftPoint, setDraftPoint] = useState<Point | null>(null);
    const [onlySelected, setOnlySelected] = useState(true);

    const selected =
        itinerary.legs.find((leg) => leg.id === selectedId) ??
        itinerary.legs[0] ??
        null;
    const entries = useMemo(
        () =>
            onlySelected && selected
                ? itinerary.entries.filter((e) => e.leg_id === selected.id)
                : itinerary.entries,
        [itinerary.entries, onlySelected, selected],
    );

    const { totals } = itinerary;

    return (
        <>
            <Head title={`Planear · ${itinerary.name}`} />

            <div className="flex min-h-full flex-1 flex-col">
                {/* Barra da rota */}
                <div className="flex flex-wrap items-center gap-3 border-b bg-card px-4 py-3">
                    <div className="min-w-0">
                        <h1 className="truncate font-display text-2xl font-bold">
                            {itinerary.name}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {totals.stages}{' '}
                            {totals.stages === 1 ? 'dia' : 'dias'} ·{' '}
                            {formatDistance(totals.distance_m)} · ↑{' '}
                            {formatElevation(totals.elevation_gain_m)}
                            {totals.optional > 0 &&
                                ` · ${totals.optional} ${totals.optional === 1 ? 'variante opcional' : 'variantes opcionais'}`}
                        </p>
                    </div>
                    <div className="ml-auto flex flex-wrap gap-2">
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() => setShowSettings((v) => !v)}
                            aria-expanded={showSettings}
                        >
                            <Settings /> Definições
                        </Button>
                        <Button
                            variant="outline"
                            size="sm"
                            asChild
                            disabled={itinerary.legs.length === 0}
                        >
                            <a href={download.url(itinerary.slug)}>
                                <Download /> GPX da rota
                            </a>
                        </Button>
                        <Button size="sm" asChild>
                            <Link href={show(itinerary.slug)}>
                                <Eye /> Ver rota
                            </Link>
                        </Button>
                    </div>
                </div>

                {showSettings && (
                    <SettingsPanel
                        itinerary={itinerary}
                        activityTypes={activityTypes}
                        onClose={() => setShowSettings(false)}
                    />
                )}

                <div className="flex flex-1 flex-col lg:flex-row">
                    {/* Tracks da rota */}
                    <aside className="flex flex-col gap-3 border-b bg-card p-4 lg:w-80 lg:shrink-0 lg:border-r lg:border-b-0">
                        <h2 className="text-xs font-bold tracking-wide text-muted-foreground">
                            TRACKS
                        </h2>

                        {itinerary.legs.length === 0 && (
                            <p className="text-sm text-muted-foreground">
                                Ainda não há tracks. Junta um por dia; as
                                variantes opcionais podem ser alternativa a um
                                dia.
                            </p>
                        )}

                        <ol className="flex flex-col gap-2">
                            {itinerary.legs.map((leg) => (
                                <li key={leg.id}>
                                    <LegButton
                                        leg={leg}
                                        selected={leg.id === selected?.id}
                                        onClick={() => setSelectedId(leg.id)}
                                    />
                                </li>
                            ))}
                        </ol>

                        {selected && (
                            <LegActions
                                itinerary={itinerary}
                                leg={selected}
                                point={draftPoint}
                                onReshaped={() => setDraftPoint(null)}
                            />
                        )}

                        {adding ? (
                            <AddLegForm
                                itinerary={itinerary}
                                availableTracks={availableTracks}
                                maxUploadKb={maxUploadKb}
                                onCancel={
                                    itinerary.legs.length > 0
                                        ? () => setAdding(false)
                                        : undefined
                                }
                                onAdded={() => setAdding(false)}
                            />
                        ) : (
                            <button
                                type="button"
                                onClick={() => setAdding(true)}
                                className="flex min-h-11 items-center justify-center gap-1 rounded-xl border-2 border-dashed border-muted-foreground/40 text-sm font-bold text-forest hover:border-forest"
                            >
                                <Plus className="size-4" /> Track (dia ou
                                variante)
                            </button>
                        )}
                    </aside>

                    {/* Mapa e números do track selecionado */}
                    <section className="flex min-w-0 flex-1 flex-col">
                        <ResizableMapFrame
                            storageKey="planner"
                            defaultHeight="max(420px, calc(100svh - 14rem))"
                            minHeight={280}
                        >
                            <LegsMap
                                legs={itinerary.legs}
                                selectedId={selected?.id ?? null}
                                entries={itinerary.entries}
                                draftPoint={draftPoint}
                                onMapClick={setDraftPoint}
                                className="absolute inset-0"
                            />
                            <p className="absolute top-3 left-3 max-w-xs rounded-lg bg-card/95 px-3 py-2 text-sm shadow">
                                Clica no mapa para marcar o local de uma nota,
                                POI ou foto do feed, ou onde dividir o track.
                            </p>
                        </ResizableMapFrame>
                        {selected && (
                            <div className="border-t bg-card px-5 py-3">
                                <LegStats leg={selected} />
                            </div>
                        )}
                    </section>

                    {/* Feed da rota */}
                    <aside className="flex flex-col gap-3 border-t bg-card p-4 lg:w-96 lg:shrink-0 lg:border-t-0 lg:border-l">
                        <div className="flex items-baseline justify-between gap-2">
                            <h2 className="font-display text-xl font-bold">
                                Feed da rota
                            </h2>
                            {selected && (
                                <label className="flex items-center gap-1.5 text-xs text-muted-foreground">
                                    <input
                                        type="checkbox"
                                        checked={onlySelected}
                                        onChange={(e) =>
                                            setOnlySelected(e.target.checked)
                                        }
                                        className="accent-forest"
                                    />
                                    Só {selected.label}
                                </label>
                            )}
                        </div>

                        <FeedComposer
                            itinerary={itinerary}
                            leg={selected}
                            poiCategories={poiCategories}
                            point={draftPoint}
                            onClearPoint={() => setDraftPoint(null)}
                        />

                        {entries.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                Sem entradas
                                {onlySelected && selected
                                    ? ` em ${selected.label}`
                                    : ''}
                                .
                            </p>
                        ) : (
                            <div className="flex flex-col gap-3">
                                {entries.map((entry) => (
                                    <FeedEntry
                                        key={entry.id}
                                        entry={entry}
                                        canDelete
                                        compact
                                    />
                                ))}
                            </div>
                        )}
                    </aside>
                </div>
            </div>
        </>
    );
}

ItineraryPlanner.layout = (props: Props) => ({
    breadcrumbs: [
        { title: 'Rotas', href: index() },
        { title: props.itinerary.name, href: show(props.itinerary.slug) },
        { title: 'Planear', href: '#' },
    ],
});

function LegButton({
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
                'flex w-full flex-col gap-0.5 rounded-xl border-2 px-3 py-2 text-left transition',
                optional ? 'border-dashed' : 'border-solid',
                selected
                    ? 'border-forest bg-accent'
                    : optional
                      ? 'border-variant/60 bg-card'
                      : 'border-border bg-card',
            )}
        >
            <span
                className="flex items-center gap-2 text-xs font-bold"
                style={{
                    color: optional ? legColors.optional : legColors.stage,
                }}
            >
                {leg.label}
                {leg.alternative_to_label && (
                    <span className="font-normal text-muted-foreground">
                        · alternativa ao {leg.alternative_to_label}
                    </span>
                )}
            </span>
            <span className="text-sm font-semibold">{leg.name}</span>
            <span className="text-xs text-muted-foreground">
                {formatDistance(leg.track.distance_m)} · ↑{' '}
                {formatElevation(leg.track.elevation_gain_m)}
            </span>
        </button>
    );
}

function LegActions({
    itinerary,
    leg,
    point,
    onReshaped,
}: {
    itinerary: Itinerary;
    leg: ItineraryLeg;
    point: Point | null;
    onReshaped: () => void;
}) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [busy, setBusy] = useState(false);
    const index = itinerary.legs.findIndex((l) => l.id === leg.id);
    const nextStage =
        leg.kind === 'stage'
            ? itinerary.legs.slice(index + 1).find((l) => l.kind === 'stage')
            : undefined;
    const params = { itinerary: itinerary.slug, leg: leg.id };
    const options = {
        preserveScroll: true,
        preserveState: true,
        onStart: () => setBusy(true),
        onFinish: () => setBusy(false),
        onSuccess: onReshaped,
    };

    const merge = () => {
        if (
            nextStage &&
            confirm(
                `Juntar "${leg.name}" e "${nextStage.name}" numa só etapa? Os dois tracks continuam guardados.`,
            )
        ) {
            router.post(ItineraryLegController.merge.url(params), {}, options);
        }
    };

    const split = () => {
        if (point) {
            router.post(
                ItineraryLegController.split.url(params),
                point,
                options,
            );
        }
    };

    const url = ItineraryLegController.update.url({
        itinerary: itinerary.slug,
        leg: leg.id,
    });
    const patch = (data: Record<string, string | number | null>) =>
        router.patch(url, data, { preserveScroll: true, preserveState: true });
    const stages = itinerary.legs.filter(
        (l) => l.kind === 'stage' && l.id !== leg.id,
    );
    const isFirst = itinerary.legs[0]?.id === leg.id;
    const isLast = itinerary.legs[itinerary.legs.length - 1]?.id === leg.id;

    const remove = () => {
        if (
            confirm(`Tirar "${leg.name}" da rota? O track continua guardado.`)
        ) {
            router.delete(
                ItineraryLegController.destroy.url({
                    itinerary: itinerary.slug,
                    leg: leg.id,
                }),
                { preserveScroll: true },
            );
        }
    };

    return (
        <div className="flex flex-col gap-2 rounded-xl bg-muted p-3 text-sm">
            <div className="flex items-center gap-1">
                <span className="mr-auto text-xs font-bold text-muted-foreground">
                    {leg.label.toUpperCase()}
                </span>
                <Button
                    variant="ghost"
                    size="icon"
                    disabled={isFirst}
                    onClick={() => patch({ move: 'up' })}
                    aria-label="Mover para cima"
                >
                    <ArrowUp />
                </Button>
                <Button
                    variant="ghost"
                    size="icon"
                    disabled={isLast}
                    onClick={() => patch({ move: 'down' })}
                    aria-label="Mover para baixo"
                >
                    <ArrowDown />
                </Button>
                <Button
                    variant="ghost"
                    size="icon"
                    onClick={remove}
                    aria-label="Tirar da rota"
                >
                    <Trash2 />
                </Button>
            </div>

            <label className="grid gap-1">
                <span className="text-xs text-muted-foreground">
                    Nome nesta rota
                </span>
                <Input
                    key={leg.id}
                    defaultValue={leg.name}
                    onBlur={(e) =>
                        e.target.value.trim() !== leg.name &&
                        patch({ name: e.target.value.trim() || null })
                    }
                />
            </label>

            <label className="grid gap-1">
                <span className="text-xs text-muted-foreground">Tipo</span>
                <select
                    className={selectClass}
                    value={leg.kind}
                    onChange={(e) => patch({ kind: e.target.value })}
                >
                    <option value="stage">Etapa (conta como um dia)</option>
                    <option value="optional">Opcional / variante</option>
                </select>
            </label>

            {leg.kind === 'optional' && (
                <label className="grid gap-1">
                    <span className="text-xs text-muted-foreground">
                        Alternativa a
                    </span>
                    <select
                        className={selectClass}
                        value={leg.alternative_to_id ?? ''}
                        onChange={(e) =>
                            patch({
                                alternative_to_id: e.target.value
                                    ? Number(e.target.value)
                                    : null,
                            })
                        }
                    >
                        <option value="">Nenhuma etapa</option>
                        {stages.map((stage) => (
                            <option key={stage.id} value={stage.id}>
                                {stage.label} · {stage.name}
                            </option>
                        ))}
                    </select>
                </label>
            )}

            <div className="grid gap-2 border-t border-border/60 pt-2">
                {leg.kind === 'stage' && (
                    <Button
                        variant="outline"
                        size="sm"
                        disabled={!nextStage || busy}
                        onClick={merge}
                        title={
                            nextStage
                                ? `Juntar com ${nextStage.label.toLowerCase()}`
                                : 'Não há etapa a seguir'
                        }
                    >
                        <Merge /> Unir com a etapa seguinte
                    </Button>
                )}
                <Button
                    variant="outline"
                    size="sm"
                    disabled={!point || busy}
                    onClick={split}
                >
                    <Scissors /> Dividir no ponto marcado
                </Button>
                {!point && (
                    <p className="text-xs text-muted-foreground">
                        Para dividir, clica no mapa em cima deste track.
                    </p>
                )}
                <InputError message={errors.leg} />
            </div>
        </div>
    );
}

function AddLegForm({
    itinerary,
    availableTracks,
    maxUploadKb,
    onCancel,
    onAdded,
}: {
    itinerary: Itinerary;
    availableTracks: ReusableTrack[];
    maxUploadKb: number;
    onCancel?: () => void;
    onAdded: () => void;
}) {
    const [source, setSource] = useState<'reuse' | 'upload'>(
        availableTracks.length > 0 ? 'reuse' : 'upload',
    );
    const [kind, setKind] = useState<'stage' | 'optional'>('stage');
    const stages = itinerary.legs.filter((l) => l.kind === 'stage');
    const mine = availableTracks.filter((t) => t.mine);
    const others = availableTracks.filter((t) => !t.mine);

    return (
        <Form
            {...ItineraryLegController.store.form(itinerary.slug)}
            options={{ preserveScroll: true }}
            onSuccess={onAdded}
            className="flex flex-col gap-3 rounded-xl border-2 border-forest/30 p-3"
        >
            {({ processing, errors, progress }) => (
                <>
                    <div className="flex items-center justify-between">
                        <span className="text-sm font-bold">Juntar track</span>
                        {onCancel && (
                            <button
                                type="button"
                                onClick={onCancel}
                                aria-label="Cancelar"
                                className="text-muted-foreground"
                            >
                                <X className="size-4" />
                            </button>
                        )}
                    </div>

                    <div
                        className="grid grid-cols-2 gap-1 rounded-lg bg-muted p-1 text-sm font-semibold"
                        role="radiogroup"
                        aria-label="Origem do track"
                    >
                        {(
                            [
                                ['reuse', 'Reutilizar'],
                                ['upload', 'Carregar GPX/FIT'],
                            ] as const
                        ).map(([value, label]) => (
                            <button
                                key={value}
                                type="button"
                                role="radio"
                                aria-checked={source === value}
                                onClick={() => setSource(value)}
                                className={cn(
                                    'min-h-9 rounded-md',
                                    source === value
                                        ? 'bg-forest text-white'
                                        : '',
                                )}
                            >
                                {label}
                            </button>
                        ))}
                    </div>

                    {source === 'reuse' ? (
                        <div className="grid gap-1">
                            <Label htmlFor="track_id">Track</Label>
                            <select
                                id="track_id"
                                name="track_id"
                                required
                                className={selectClass}
                                defaultValue=""
                            >
                                <option value="" disabled>
                                    Escolhe um track…
                                </option>
                                {mine.length > 0 && (
                                    <optgroup label="Os meus">
                                        {mine.map((t) => (
                                            <option key={t.id} value={t.id}>
                                                {t.name} ·{' '}
                                                {formatDistance(t.distance_m)}
                                            </option>
                                        ))}
                                    </optgroup>
                                )}
                                {others.length > 0 && (
                                    <optgroup label="Públicos">
                                        {others.map((t) => (
                                            <option key={t.id} value={t.id}>
                                                {t.name} ·{' '}
                                                {formatDistance(t.distance_m)}
                                            </option>
                                        ))}
                                    </optgroup>
                                )}
                            </select>
                            <InputError message={errors.track_id} />
                        </div>
                    ) : (
                        <div className="grid gap-1">
                            <Label htmlFor="file">
                                Ficheiro (até {Math.round(maxUploadKb / 1024)}{' '}
                                MB)
                            </Label>
                            <Input
                                id="file"
                                name="file"
                                type="file"
                                accept=".gpx,.fit"
                                required
                            />
                            {progress && (
                                <progress
                                    value={progress.percentage}
                                    max="100"
                                    className="w-full"
                                />
                            )}
                            <InputError message={errors.file} />
                        </div>
                    )}

                    <div className="grid gap-1">
                        <Label htmlFor="kind">Tipo</Label>
                        <select
                            id="kind"
                            name="kind"
                            className={selectClass}
                            value={kind}
                            onChange={(e) =>
                                setKind(e.target.value as 'stage' | 'optional')
                            }
                        >
                            <option value="stage">
                                Etapa (dia {stages.length + 1})
                            </option>
                            <option value="optional">
                                Opcional / variante
                            </option>
                        </select>
                    </div>

                    {kind === 'optional' && stages.length > 0 && (
                        <div className="grid gap-1">
                            <Label htmlFor="alternative_to_id">
                                Alternativa a
                            </Label>
                            <select
                                id="alternative_to_id"
                                name="alternative_to_id"
                                className={selectClass}
                                defaultValue=""
                            >
                                <option value="">Nenhuma etapa</option>
                                {stages.map((stage) => (
                                    <option key={stage.id} value={stage.id}>
                                        {stage.label} · {stage.name}
                                    </option>
                                ))}
                            </select>
                            <InputError message={errors.alternative_to_id} />
                        </div>
                    )}

                    <div className="grid gap-1">
                        <Label htmlFor="leg_name">
                            Nome nesta rota (opcional)
                        </Label>
                        <Input
                            id="leg_name"
                            name="name"
                            placeholder="Ex.: Porto → Vilarinho"
                        />
                    </div>

                    <Button disabled={processing}>
                        {processing && <Spinner />}
                        Juntar à rota
                    </Button>

                    <Link
                        href={TrackEditorController.create.url({
                            query: { rota: itinerary.slug, tipo: kind },
                        })}
                        className="flex items-center justify-center gap-1.5 text-sm font-semibold text-forest hover:underline"
                    >
                        <PenLine className="size-4" />
                        Ou desenha um track novo no editor
                    </Link>
                </>
            )}
        </Form>
    );
}

function FeedComposer({
    itinerary,
    leg,
    poiCategories,
    point,
    onClearPoint,
}: {
    itinerary: Itinerary;
    leg: ItineraryLeg | null;
    poiCategories: PoiCategoryOption[];
    point: Point | null;
    onClearPoint: () => void;
}) {
    const [type, setType] = useState<EntryType>('note');

    return (
        <Form
            {...ItineraryEntryController.store.form(itinerary.slug)}
            options={{ preserveScroll: true, preserveState: true }}
            resetOnSuccess
            onSuccess={onClearPoint}
            className="flex flex-col gap-2 rounded-2xl border p-3"
        >
            {({ processing, errors }) => (
                <>
                    <input type="hidden" name="type" value={type} />
                    {leg && (
                        <input
                            type="hidden"
                            name="itinerary_track_id"
                            value={leg.id}
                        />
                    )}
                    {point && (
                        <>
                            <input type="hidden" name="lat" value={point.lat} />
                            <input type="hidden" name="lon" value={point.lon} />
                        </>
                    )}

                    <div
                        className="flex gap-1.5"
                        role="radiogroup"
                        aria-label="Tipo de entrada"
                    >
                        {(Object.keys(entryStyles) as EntryType[]).map(
                            (key) => (
                                <button
                                    key={key}
                                    type="button"
                                    role="radio"
                                    aria-checked={type === key}
                                    onClick={() => setType(key)}
                                    className="min-h-8 rounded-lg px-2.5 text-sm font-semibold"
                                    style={
                                        type === key
                                            ? {
                                                  color: entryStyles[key].fg,
                                                  background:
                                                      entryStyles[key].bg,
                                              }
                                            : undefined
                                    }
                                >
                                    {entryStyles[key].label}
                                </button>
                            ),
                        )}
                    </div>

                    <Input
                        name="title"
                        required
                        placeholder={
                            type === 'poi'
                                ? 'Nome do POI'
                                : type === 'photo'
                                  ? 'Legenda da foto'
                                  : 'Título da nota'
                        }
                        aria-label="Título"
                    />
                    <InputError message={errors.title} />

                    <textarea
                        name="body"
                        rows={2}
                        placeholder="Detalhes (opcional)"
                        aria-label="Detalhes"
                        className="rounded-md border border-input bg-card px-3 py-2 text-sm"
                    />

                    {type === 'poi' && (
                        <>
                            <select
                                name="poi_category_id"
                                required
                                defaultValue=""
                                className={selectClass}
                                aria-label="Categoria do POI"
                            >
                                <option value="" disabled>
                                    Categoria…
                                </option>
                                {poiCategories.map((c) => (
                                    <option key={c.id} value={c.id}>
                                        {c.name}
                                    </option>
                                ))}
                            </select>
                            <InputError message={errors.poi_category_id} />
                        </>
                    )}

                    {type === 'photo' && (
                        <>
                            <Input
                                name="photo"
                                type="file"
                                accept="image/*"
                                required
                                aria-label="Foto"
                            />
                            <InputError message={errors.photo} />
                        </>
                    )}

                    <div className="flex items-center gap-2 text-xs text-muted-foreground">
                        <MapPin className="size-3.5" />
                        {point ? (
                            <>
                                <span>
                                    {point.lat.toFixed(5)},{' '}
                                    {point.lon.toFixed(5)}
                                </span>
                                <button
                                    type="button"
                                    onClick={onClearPoint}
                                    className="underline"
                                >
                                    limpar
                                </button>
                            </>
                        ) : (
                            <span>
                                {type === 'poi'
                                    ? 'Clica no mapa para marcar o POI.'
                                    : 'Sem local (clica no mapa para marcar).'}
                            </span>
                        )}
                    </div>
                    <InputError message={errors.lat} />

                    <Button
                        size="sm"
                        disabled={processing}
                        className="self-end"
                    >
                        {processing && <Spinner />}
                        Publicar{leg ? ` em ${leg.label}` : ''}
                    </Button>
                </>
            )}
        </Form>
    );
}

function SettingsPanel({
    itinerary,
    activityTypes,
    onClose,
}: {
    itinerary: Itinerary;
    activityTypes: SelectOption[];
    onClose: () => void;
}) {
    const remove = () => {
        if (
            confirm(
                'Apagar esta rota e o seu feed? Os tracks continuam guardados.',
            )
        ) {
            router.delete(ItineraryController.destroy.url(itinerary.slug));
        }
    };

    return (
        <div className="border-b bg-card px-4 py-4">
            <Form
                {...ItineraryController.update.form(itinerary.slug)}
                options={{ preserveScroll: true }}
                onSuccess={onClose}
                className="grid max-w-2xl gap-4"
            >
                {({ processing, errors }) => (
                    <>
                        <ItinerarySettingsFields
                            activityTypes={activityTypes}
                            errors={errors}
                            defaults={{
                                name: itinerary.name,
                                description: itinerary.description,
                                activity_type: itinerary.activity_type,
                                visibility: itinerary.visibility,
                            }}
                        />
                        <div className="flex gap-2">
                            <Button disabled={processing}>Guardar</Button>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={onClose}
                            >
                                Cancelar
                            </Button>
                            <Button
                                type="button"
                                variant="destructive"
                                className="ml-auto"
                                onClick={remove}
                            >
                                <Trash2 /> Apagar rota
                            </Button>
                        </div>
                    </>
                )}
            </Form>
        </div>
    );
}
