import { Link, router } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import ItineraryLegController from '@/actions/App/Http/Controllers/ItineraryLegController';
import { selectClass } from '@/components/itinerary-settings-fields';
import { LegsMap } from '@/components/legs-map';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useSmallScreen } from '@/hooks/use-small-screen';
import { formatDistance } from '@/lib/format';
import { cn } from '@/lib/utils';
import { edit } from '@/routes/itineraries';
import {
    index as extensionOptions,
    preview as previewRoute,
    store as extend,
} from '@/routes/itineraries/extension';
import type { ItineraryLeg } from '@/types';

type Side = 'after' | 'before';

type Option = {
    key: string;
    name: string;
    caminho: string;
    distance_m: number;
    stages: number;
};

/** Pontas do nome de uma etapa ("Barcelos → Tui"). */
const ends = (name: string) => name.split(/\s*→\s*/);

/**
 * Continuar a rota pelas etapas de um Caminho, no fim ou no início. Para o
 * resto (um trilho ou um GPX) segue-se para a página de editar.
 */
export function AddStages({
    slug,
    stages,
    onPreview,
}: {
    slug: string;
    stages: ItineraryLeg[];
    /** O que se está a escolher, para o mostrar no mapa da página. */
    onPreview: (leg: ItineraryLeg | null) => void;
}) {
    const [open, setOpen] = useState(false);
    const [side, setSide] = useState<Side>('after');
    const [options, setOptions] = useState<Record<Side, Option[]> | null>(null);
    const [failed, setFailed] = useState(false);
    const [chosen, setChosen] = useState('');
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState<string | null>(null);
    // As etapas mudaram: as opções de antes já não servem.
    const version = stages.map((s) => s.id).join('-');

    useEffect(() => {
        setOptions(null);
        setChosen('');
        setFailed(false);

        if (!open) {
            return;
        }

        const controller = new AbortController();
        fetch(extensionOptions.url(slug), {
            headers: { Accept: 'application/json' },
            signal: controller.signal,
        })
            .then(async (response) => {
                if (!response.ok) {
                    throw new Error(String(response.status));
                }

                setOptions((await response.json()) as Record<Side, Option[]>);
            })
            .catch(() => {
                if (!controller.signal.aborted) {
                    setFailed(true);
                }
            });

        return () => controller.abort();
    }, [open, slug, version]);

    const [previewed, setPreviewed] = useState<ItineraryLeg | null>(null);
    // No telemóvel o mapa da página fica longe da lista.
    const small = useSmallScreen();
    const previewRef = useRef(onPreview);
    previewRef.current = (leg) => {
        setPreviewed(leg);
        onPreview(leg);
    };
    useEffect(() => {
        if (!open || chosen === '') {
            previewRef.current(null);

            return;
        }

        const controller = new AbortController();
        fetch(previewRoute.url(slug, { query: { side, key: chosen } }), {
            headers: { Accept: 'application/json' },
            signal: controller.signal,
        })
            .then(async (response) => {
                if (response.ok) {
                    const { coordinates } = (await response.json()) as {
                        coordinates: [number, number][];
                    };
                    previewRef.current(previewLeg(chosen, coordinates));
                }
            })
            // Sem o traçado ainda se pode adicionar.
            .catch(() => undefined);

        return () => controller.abort();
    }, [open, slug, side, chosen]);
    useEffect(() => () => previewRef.current(null), []);

    if (!open) {
        return (
            <button
                type="button"
                onClick={() => setOpen(true)}
                className="flex min-h-12 w-full items-center justify-center gap-1.5 rounded-2xl border-2 border-dashed border-muted-foreground/40 font-semibold text-forest hover:border-forest"
            >
                <Plus className="size-4" /> Adicionar etapas
            </button>
        );
    }

    const list = options?.[side] ?? [];
    const groups = [...new Set(list.map((o) => o.caminho))];
    const option = list.find((o) => o.key === chosen);
    const first = ends(stages[0]?.name ?? '')[0];
    const last = ends(stages[stages.length - 1]?.name ?? '').pop();

    const save = () =>
        router.post(
            extend.url(slug),
            { side, key: chosen },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => {
                    setSaving(true);
                    setError(null);
                },
                onError: (errors) => setError(Object.values(errors)[0]),
                onSuccess: () => {
                    setOpen(false);
                },
                onFinish: () => setSaving(false),
            },
        );

    return (
        <section
            aria-label="Adicionar etapas"
            className="flex flex-col gap-3 rounded-2xl border-2 border-forest bg-card p-4 text-sm"
        >
            <h3 className="text-base font-semibold">Adicionar etapas</h3>
            <div className="flex flex-wrap gap-2">
                {(
                    [
                        ['after', `Depois de ${last || 'o fim'}`],
                        ['before', `Antes de ${first || 'o início'}`],
                    ] as const
                ).map(([key, label]) => (
                    <button
                        key={key}
                        type="button"
                        aria-pressed={side === key}
                        onClick={() => {
                            setSide(key);
                            setChosen('');
                            setError(null);
                        }}
                        className={cn(
                            'min-h-10 rounded-full border px-4 text-left font-semibold',
                            side === key
                                ? 'border-forest bg-forest text-white'
                                : 'text-muted-foreground',
                        )}
                    >
                        {label}
                    </button>
                ))}
            </div>

            <div className="grid gap-2" aria-live="polite">
                {failed ? (
                    <p>
                        Não conseguimos ver por onde a rota pode continuar.
                        Fecha e tenta outra vez.
                    </p>
                ) : options === null ? (
                    <p className="flex items-center gap-2 text-muted-foreground">
                        <Spinner /> A ver que Caminhos e GR passam aqui…
                    </p>
                ) : list.length === 0 ? (
                    <p className="text-muted-foreground">
                        {side === 'after'
                            ? 'Nenhum Caminho ou GR continua a partir daqui.'
                            : 'Nenhum Caminho ou GR chega até aqui.'}{' '}
                        Podes juntar um trilho teu ou um GPX.
                    </p>
                ) : (
                    <>
                        <Label htmlFor="extend-to">
                            {side === 'after'
                                ? 'Até onde queres continuar?'
                                : 'De onde queres sair?'}
                        </Label>
                        <select
                            id="extend-to"
                            className={selectClass}
                            value={chosen}
                            onChange={(e) => setChosen(e.target.value)}
                        >
                            <option value="">Escolhe uma terra</option>
                            {groups.map((caminho) => (
                                <optgroup key={caminho} label={caminho}>
                                    {list
                                        .filter((o) => o.caminho === caminho)
                                        .map((o) => (
                                            <option key={o.key} value={o.key}>
                                                {o.name} (mais{' '}
                                                {formatDistance(o.distance_m)})
                                            </option>
                                        ))}
                                </optgroup>
                            ))}
                        </select>
                    </>
                )}
                {small && previewed && (
                    <LegsMap
                        legs={[...stages, previewed]}
                        className="h-56 overflow-hidden rounded-xl border"
                    />
                )}
                {error && <p className="text-destructive">{error}</p>}
            </div>

            <div className="flex flex-wrap items-center gap-2">
                <Button size="sm" disabled={!option || saving} onClick={save}>
                    {saving && <Spinner />}
                    {option
                        ? `Adicionar ${side === 'after' ? 'até' : 'desde'} ${option.name}`
                        : 'Adicionar'}
                </Button>
                <Button
                    size="sm"
                    variant="ghost"
                    disabled={saving}
                    onClick={() => setOpen(false)}
                >
                    Cancelar
                </Button>
                <Link
                    href={edit(slug, { query: { juntar: 1 } })}
                    className="ml-auto font-semibold text-forest hover:underline"
                >
                    Juntar trilho ou GPX
                </Link>
            </div>
        </section>
    );
}

let previewId = 0;

/** O traçado por juntar, como uma variante (tracejado) no mapa. */
function previewLeg(key: string, line: [number, number][]): ItineraryLeg {
    const lons = line.map(([lon]) => lon);
    const lats = line.map(([, lat]) => lat);
    // Cada escolha tem um id novo, para o mapa voltar a ajustar a vista.
    const id = --previewId;

    return {
        id,
        kind: 'optional',
        position: 0,
        day: null,
        label: '',
        name: key,
        alternative_to_id: null,
        alternative_to_label: null,
        track: {
            id,
            name: '',
            distance_m: 0,
            elevation_gain_m: null,
            elevation_loss_m: null,
            max_elevation_m: null,
            bbox: [
                Math.min(...lons),
                Math.min(...lats),
                Math.max(...lons),
                Math.max(...lats),
            ],
            geometry: { type: 'LineString', coordinates: line },
        },
    };
}

/** Tira uma etapa da rota; diz antes o que muda. */
export function RemoveStage({
    slug,
    stages,
    leg,
    onRemoved,
}: {
    slug: string;
    stages: ItineraryLeg[];
    leg: ItineraryLeg;
    /** A etapa que fica no lugar dela. */
    onRemoved?: (neighbour: ItineraryLeg) => void;
}) {
    const [busy, setBusy] = useState(false);
    const index = stages.findIndex((s) => s.id === leg.id);
    const previous = stages[index - 1];
    const next = stages[index + 1];
    const neighbour = next ?? previous;

    // Uma rota sem etapas não serve para nada: apaga-se a rota.
    if (index < 0 || !neighbour) {
        return null;
    }

    const effect =
        previous && next
            ? `Fica um salto na rota entre ${ends(previous.name).pop()} e ${ends(next.name)[0]}.`
            : previous
              ? `A rota passa a acabar em ${ends(previous.name).pop()}.`
              : `A rota passa a começar em ${ends(next.name)[0]}.`;

    return (
        <Button
            type="button"
            variant="ghost"
            size="sm"
            disabled={busy}
            className="self-start text-destructive"
            onClick={() => {
                if (
                    confirm(
                        `Remover a etapa "${leg.name}"? ${effect} Os dias seguintes são renumerados e o trilho continua guardado.`,
                    )
                ) {
                    router.delete(
                        ItineraryLegController.destroy.url({
                            itinerary: slug,
                            leg: leg.id,
                        }),
                        {
                            preserveScroll: true,
                            preserveState: true,
                            onStart: () => setBusy(true),
                            onSuccess: () => onRemoved?.(neighbour),
                            onFinish: () => setBusy(false),
                        },
                    );
                }
            }}
        >
            {busy ? <Spinner /> : <Trash2 />} Remover etapa
        </Button>
    );
}
