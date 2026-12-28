import { Head, Link, useForm } from '@inertiajs/react';
import { Eraser, Layers, PenLine, Trash2, Undo2 } from 'lucide-react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import TrackEditorController from '@/actions/App/Http/Controllers/TrackEditorController';
import { candidateColor, EditorMap } from '@/components/editor-map';
import { ElevationProfile } from '@/components/elevation-profile';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { formatDistance, formatElevation } from '@/lib/format';
import { legColors } from '@/lib/itinerary';
import type {
    CandidateTrack,
    Coordinate,
    EditorSegment,
    LegElevations,
    RoutingOptions,
} from '@/lib/track-editor';
import {
    composedLine,
    gainAndLoss,
    joinedSegments,
    lastPoint,
    legKey,
    lineDistance,
    payloadSegments,
} from '@/lib/track-editor';
import { cn } from '@/lib/utils';
import { edit as editItinerary } from '@/routes/itineraries';
import { create as createMenu } from '@/routes';
import type { Bbox, SelectOption } from '@/types';

type Props = {
    activityTypes: SelectOption[];
    itinerary: {
        slug: string;
        name: string;
        activity_type: string;
        visibility: 'public' | 'private';
        kind: 'stage' | 'optional';
    } | null;
    initialBbox: Bbox | null;
    routing: RoutingOptions;
};

type Mode = 'draw' | 'reuse';

const selectClass = 'h-9 w-full rounded-md border bg-transparent px-3 text-sm';

export default function TrackEditor({
    activityTypes,
    itinerary,
    initialBbox,
    routing,
}: Props) {
    const [segments, setSegments] = useState<EditorSegment[]>([]);
    const [history, setHistory] = useState<EditorSegment[][]>([]);
    const [mode, setMode] = useState<Mode>('reuse');
    const [pending, setPending] = useState<{
        trackId: number;
        /** Todos os trilhos debaixo do primeiro clique. */
        trackIds: number[];
        point: [number, number];
    } | null>(null);
    const [candidates, setCandidates] = useState<CandidateTrack[]>([]);
    const [hint, setHint] = useState<string | null>(null);
    const [slicing, setSlicing] = useState(false);
    const [follow, setFollow] = useState(routing.available);
    const [profile, setProfile] = useState(routing.profile);
    const [legElevations, setLegElevations] = useState<LegElevations>({});

    const form = useForm({
        name: '',
        description: '',
        activity_type: itinerary?.activity_type ?? 'hiking',
        visibility: itinerary?.visibility ?? 'private',
    });

    const change = (next: EditorSegment[]) => {
        setHistory((h) => [...h, segments]);
        setSegments(next);
    };

    const undo = () => {
        setPending(null);
        setHistory((h) => {
            if (h.length) {
                setSegments(h[h.length - 1]);
            }

            return h.slice(0, -1);
        });
    };

    // Trilhos à volta, para reutilizar (pedido com um pequeno atraso).
    const viewTimer = useRef<ReturnType<typeof setTimeout>>(undefined);
    const onViewChange = useCallback((bbox: Bbox) => {
        clearTimeout(viewTimer.current);
        viewTimer.current = setTimeout(async () => {
            const response = await fetch(
                TrackEditorController.candidates.url({
                    query: { bbox: bbox.map((n) => n.toFixed(5)).join(',') },
                }),
                { headers: { Accept: 'application/json' } },
            );

            if (response.ok) {
                setCandidates(
                    ((await response.json()) as { data: CandidateTrack[] })
                        .data,
                );
            }
        }, 300);
    }, []);
    useEffect(() => () => clearTimeout(viewTimer.current), []);

    /** Caminho entre dois pontos pelos trilhos e estradas (BRouter). */
    const snap = async (
        from: Coordinate,
        to: [number, number],
    ): Promise<Coordinate[] | null> => {
        try {
            const response = await fetch(
                TrackEditorController.snap.url({
                    query: {
                        from: `${from[0]},${from[1]}`,
                        to: `${to[0]},${to[1]}`,
                        profile,
                    },
                }),
                { headers: { Accept: 'application/json' } },
            );
            const body = (await response.json()) as {
                coordinates?: Coordinate[];
                message?: string;
            };

            if (response.ok && body.coordinates?.length) {
                // O primeiro ponto é o fim do troço anterior.
                return body.coordinates.slice(1);
            }

            setHint(
                `${body.message ?? 'Não foi possível seguir os caminhos.'} Liguei em linha reta.`,
            );
        } catch {
            setHint(
                'O encaixe nos caminhos não respondeu. Liguei em linha reta.',
            );
        }

        return null;
    };

    /** Altitude do terreno numa reta desenhada, para o perfil antes de guardar. */
    const fetchLegElevation = async (from: Coordinate, to: Coordinate) => {
        const key = legKey(from, to);

        if (legElevations[key]) {
            return;
        }

        try {
            const response = await fetch(
                TrackEditorController.elevation.url({
                    query: {
                        from: `${from[0]},${from[1]}`,
                        to: `${to[0]},${to[1]}`,
                    },
                }),
                { headers: { Accept: 'application/json' } },
            );
            const body = (await response.json()) as {
                coordinates?: Coordinate[] | null;
            };

            if (response.ok && body.coordinates) {
                const coordinates = body.coordinates;
                setLegElevations((legs) => ({ ...legs, [key]: coordinates }));
            }
        } catch {
            // Sem altitude na pré-visualização; o servidor calcula ao guardar.
        }
    };

    const onMapClick = async (point: [number, number], trackIds: number[]) => {
        setHint(null);

        if (mode === 'draw') {
            const start = lastPoint(segments);

            if (follow && routing.available && start) {
                setSlicing(true);
                const snapped = await snap(start, point);
                setSlicing(false);

                if (snapped) {
                    const last = segments[segments.length - 1];
                    change(
                        last?.kind === 'drawn' && last.snapped
                            ? [
                                  ...segments.slice(0, -1),
                                  {
                                      ...last,
                                      points: [...last.points, ...snapped],
                                  },
                              ]
                            : [
                                  ...segments,
                                  {
                                      kind: 'drawn',
                                      snapped: true,
                                      points: snapped,
                                  },
                              ],
                    );

                    return;
                }
            }

            if (start) {
                void fetchLegElevation(start, point);
            }

            const last = segments[segments.length - 1];
            change(
                last?.kind === 'drawn' && !last.snapped
                    ? [
                          ...segments.slice(0, -1),
                          { ...last, points: [...last.points, point] },
                      ]
                    : [...segments, { kind: 'drawn', points: [point] }],
            );

            return;
        }

        if (trackIds.length === 0) {
            setHint('Clica em cima de um dos trilhos a azul.');

            return;
        }

        // Onde dois trilhos se sobrepõem, fica o que passa pelos dois cliques
        // (de preferência o que já estava escolhido).
        const shared = pending
            ? trackIds.filter((id) => pending.trackIds.includes(id))
            : [];

        if (!pending || shared.length === 0) {
            setPending({ trackId: trackIds[0], trackIds, point });

            return;
        }

        const trackId = shared.includes(pending.trackId)
            ? pending.trackId
            : shared[0];

        setSlicing(true);
        const response = await fetch(
            TrackEditorController.slice.url({
                query: {
                    track: trackId,
                    from: pending.point.join(','),
                    to: point.join(','),
                },
            }),
            { headers: { Accept: 'application/json' } },
        );
        setSlicing(false);

        const body = await response.json();

        if (!response.ok) {
            setHint(
                (
                    Object.values(body.errors ?? {})[0] as string[] | undefined
                )?.[0] ?? 'Não foi possível usar esse troço.',
            );

            return;
        }

        const track = candidates.find((c) => c.id === trackId);
        change([
            ...segments,
            {
                kind: 'reused',
                track_id: trackId,
                track_name: track?.name ?? 'Trilho',
                author: track?.author ?? '',
                from: pending.point,
                to: point,
                reversed: body.reversed as boolean,
                coordinates: body.coordinates as Coordinate[],
            },
        ]);
        setPending(null);
    };

    const line = useMemo(
        () => composedLine(segments, legElevations),
        [segments, legElevations],
    );
    const distance = lineDistance(line);
    const { gain, loss } = gainAndLoss(line);
    const pieces = joinedSegments(segments);
    const pendingTrack = pending
        ? candidates.find((c) => c.id === pending.trackId)
        : null;

    const save = (event: React.FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            itinerary: itinerary?.slug ?? null,
            kind: itinerary?.kind ?? null,
            segments: payloadSegments(segments),
        }));
        form.post(TrackEditorController.store.url());
    };

    const segmentErrors = Object.entries(form.errors)
        .filter(([key]) => key.startsWith('segments'))
        .map(([, message]) => message);

    return (
        <>
            <Head title="Desenhar trilho" />

            <div className="flex h-[calc(100svh-8rem)] flex-col md:h-[calc(100svh-4rem)] lg:flex-row">
                <aside className="flex w-full shrink-0 flex-col gap-4 overflow-y-auto border-b p-4 lg:w-96 lg:border-r lg:border-b-0">
                    <div>
                        <h1 className="font-display text-2xl font-bold">
                            Desenhar trilho
                        </h1>
                        {itinerary ? (
                            <p className="text-sm text-muted-foreground">
                                Novo{' '}
                                {itinerary.kind === 'stage'
                                    ? 'dia'
                                    : 'trilho opcional'}{' '}
                                para{' '}
                                <Link
                                    href={editItinerary(itinerary.slug)}
                                    className="font-semibold text-forest hover:underline"
                                >
                                    {itinerary.name}
                                </Link>
                            </p>
                        ) : (
                            <p className="text-sm text-muted-foreground">
                                Junta troços de trilhos que já existem e desenha
                                o que falta.
                            </p>
                        )}
                    </div>

                    <div
                        className="grid grid-cols-2 gap-1 rounded-lg bg-muted p-1 text-sm font-semibold"
                        role="radiogroup"
                        aria-label="Modo"
                    >
                        {(
                            [
                                ['reuse', 'Reutilizar troço', Layers],
                                ['draw', 'Desenhar', PenLine],
                            ] as const
                        ).map(([value, label, Icon]) => (
                            <button
                                key={value}
                                type="button"
                                role="radio"
                                aria-checked={mode === value}
                                onClick={() => {
                                    setMode(value);
                                    setPending(null);
                                    setHint(null);
                                }}
                                className={cn(
                                    'flex items-center justify-center gap-1.5 rounded-md px-2 py-1.5',
                                    mode === value
                                        ? 'bg-background shadow-sm'
                                        : 'text-muted-foreground',
                                )}
                            >
                                <Icon className="size-4" />
                                {label}
                            </button>
                        ))}
                    </div>

                    {mode === 'draw' && (
                        <div className="space-y-2 rounded-lg border p-3 text-sm">
                            <label className="flex items-center gap-2 font-semibold">
                                <input
                                    type="checkbox"
                                    className="size-4 accent-[#1E4634]"
                                    checked={follow && routing.available}
                                    disabled={!routing.available}
                                    onChange={(e) =>
                                        setFollow(e.target.checked)
                                    }
                                />
                                Seguir caminhos
                            </label>
                            {routing.available ? (
                                <select
                                    aria-label="Tipo de caminho"
                                    className={selectClass}
                                    value={profile}
                                    disabled={!follow}
                                    onChange={(e) => setProfile(e.target.value)}
                                >
                                    {routing.profiles.map((p) => (
                                        <option key={p.value} value={p.value}>
                                            {p.label}
                                        </option>
                                    ))}
                                </select>
                            ) : (
                                <p className="text-xs text-muted-foreground">
                                    O encaixe nos caminhos ainda não está ligado
                                    neste servidor: a linha vai em reta, com a
                                    altitude do terreno.
                                </p>
                            )}
                        </div>
                    )}

                    <p className="rounded-lg border border-dashed p-3 text-sm">
                        {mode === 'draw' ? (
                            follow && routing.available ? (
                                'Clica no mapa para onde queres ir: a linha segue os caminhos e estradas a partir do fim do trilho.'
                            ) : (
                                'Clica no mapa para acrescentar pontos. A linha continua em reta a partir do fim do trilho.'
                            )
                        ) : pending ? (
                            <>
                                Início marcado em{' '}
                                <strong>
                                    {pendingTrack?.name ?? 'trilho'}
                                </strong>
                                . Agora clica onde o troço acaba, no mesmo
                                trilho.
                            </>
                        ) : (
                            <>
                                Clica num trilho{' '}
                                <span
                                    className="font-semibold"
                                    style={{ color: candidateColor }}
                                >
                                    azul
                                </span>{' '}
                                onde o troço começa e depois onde acaba. Podes
                                ir no sentido contrário.
                            </>
                        )}
                        {slicing && <Spinner className="ml-2 inline" />}
                    </p>
                    {hint && (
                        <p className="text-sm text-red-600" role="alert">
                            {hint}
                        </p>
                    )}

                    <section className="space-y-2">
                        <div className="flex items-center justify-between">
                            <h2 className="text-sm font-bold">
                                Troços ({segments.length})
                            </h2>
                            <div className="flex gap-1">
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    onClick={undo}
                                    disabled={!history.length}
                                >
                                    <Undo2 /> Desfazer
                                </Button>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    onClick={() => {
                                        change([]);
                                        setPending(null);
                                    }}
                                    disabled={!segments.length}
                                >
                                    <Eraser /> Limpar
                                </Button>
                            </div>
                        </div>

                        {segments.length === 0 && (
                            <p className="text-sm text-muted-foreground">
                                Ainda sem troços.
                            </p>
                        )}

                        <ol className="space-y-1.5">
                            {segments.map((segment, i) => (
                                <li
                                    key={i}
                                    className="flex items-start gap-2 rounded-lg bg-muted p-2 text-sm"
                                >
                                    <span
                                        className="mt-1.5 h-1 w-4 shrink-0 rounded"
                                        style={{
                                            background:
                                                segment.kind === 'drawn'
                                                    ? legColors.optional
                                                    : legColors.stage,
                                        }}
                                    />
                                    <div className="min-w-0 flex-1">
                                        <span
                                            className="text-[10px] font-bold tracking-wide"
                                            style={{
                                                color:
                                                    segment.kind === 'drawn'
                                                        ? legColors.optional
                                                        : legColors.stage,
                                            }}
                                        >
                                            {segment.kind === 'drawn'
                                                ? segment.snapped
                                                    ? 'PELOS CAMINHOS'
                                                    : 'DESENHADO POR TI'
                                                : 'REUTILIZADO'}
                                        </span>
                                        <p className="truncate font-medium">
                                            {segment.kind === 'drawn'
                                                ? segment.snapped
                                                    ? 'Encaixado nos caminhos'
                                                    : `${segment.points.length} ${segment.points.length === 1 ? 'ponto' : 'pontos'}`
                                                : segment.track_name}
                                        </p>
                                        {segment.kind === 'reused' && (
                                            <p className="text-xs text-muted-foreground">
                                                de {segment.author}
                                                {segment.reversed &&
                                                    ' · sentido contrário'}
                                            </p>
                                        )}
                                    </div>
                                    <span className="shrink-0 font-semibold tabular-nums">
                                        {formatDistance(
                                            lineDistance(pieces[i]),
                                        )}
                                    </span>
                                    {i === segments.length - 1 && (
                                        <button
                                            type="button"
                                            aria-label="Tirar último troço"
                                            onClick={() =>
                                                change(segments.slice(0, -1))
                                            }
                                            className="text-muted-foreground hover:text-red-600"
                                        >
                                            <Trash2 className="size-4" />
                                        </button>
                                    )}
                                </li>
                            ))}
                        </ol>
                    </section>

                    <dl className="grid grid-cols-3 gap-2 text-center">
                        {(
                            [
                                ['Distância', formatDistance(distance)],
                                ['Subida', formatElevation(gain)],
                                ['Descida', formatElevation(loss)],
                            ] as const
                        ).map(([label, value]) => (
                            <div key={label} className="rounded-lg border p-2">
                                <dt className="text-xs text-muted-foreground">
                                    {label}
                                </dt>
                                <dd className="font-display text-lg font-bold">
                                    {value}
                                </dd>
                            </div>
                        ))}
                    </dl>

                    {line.length >= 2 && (
                        <ElevationProfile
                            geometry={{ type: 'LineString', coordinates: line }}
                        />
                    )}

                    <form
                        onSubmit={save}
                        className="space-y-3 rounded-xl border-2 border-forest/30 p-3"
                    >
                        <div className="grid gap-1">
                            <Label htmlFor="name">Nome</Label>
                            <Input
                                id="name"
                                value={form.data.name}
                                onChange={(e) =>
                                    form.setData('name', e.target.value)
                                }
                                placeholder="Ex.: Volta ao Gerês"
                                required
                            />
                            <InputError message={form.errors.name} />
                        </div>

                        <div className="grid grid-cols-2 gap-2">
                            <div className="grid gap-1">
                                <Label htmlFor="activity_type">Atividade</Label>
                                <select
                                    id="activity_type"
                                    className={selectClass}
                                    value={form.data.activity_type}
                                    onChange={(e) =>
                                        form.setData(
                                            'activity_type',
                                            e.target.value,
                                        )
                                    }
                                >
                                    {activityTypes.map((type) => (
                                        <option
                                            key={type.value}
                                            value={type.value}
                                        >
                                            {type.label}
                                        </option>
                                    ))}
                                </select>
                            </div>
                            <div className="grid gap-1">
                                <Label htmlFor="visibility">Visibilidade</Label>
                                <select
                                    id="visibility"
                                    className={selectClass}
                                    value={form.data.visibility}
                                    onChange={(e) =>
                                        form.setData(
                                            'visibility',
                                            e.target.value as
                                                | 'public'
                                                | 'private',
                                        )
                                    }
                                >
                                    <option value="public">Público</option>
                                    <option value="private">Só eu</option>
                                </select>
                            </div>
                        </div>

                        <div className="grid gap-1">
                            <Label htmlFor="description">Descrição</Label>
                            <textarea
                                id="description"
                                rows={3}
                                value={form.data.description}
                                onChange={(e) =>
                                    form.setData('description', e.target.value)
                                }
                                className="rounded-md border bg-transparent px-3 py-2 text-sm"
                            />
                        </div>

                        {segmentErrors.map((message) => (
                            <InputError key={message} message={message} />
                        ))}

                        <Button
                            className="w-full"
                            disabled={form.processing || line.length < 2}
                        >
                            {form.processing && <Spinner />}
                            {itinerary
                                ? 'Guardar e juntar à rota'
                                : 'Guardar trilho'}
                        </Button>
                        <p className="text-xs text-muted-foreground">
                            Os troços reutilizados ficam com crédito ao trilho e
                            ao autor de origem.
                        </p>
                    </form>
                </aside>

                <EditorMap
                    className="relative min-h-80 flex-1"
                    initialBbox={initialBbox}
                    candidates={candidates}
                    segments={segments}
                    mode={mode}
                    pending={pending}
                    onViewChange={onViewChange}
                    onClick={(point, trackIds) =>
                        void onMapClick(point, trackIds)
                    }
                />
            </div>
        </>
    );
}

TrackEditor.layout = {
    breadcrumbs: [
        { title: 'Criar', href: createMenu() },
        { title: 'Desenhar', href: TrackEditorController.create() },
    ],
};
