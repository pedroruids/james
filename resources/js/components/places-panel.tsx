import { Link } from '@inertiajs/react';
import { Check, ChevronDown, MapPin, Plus, Search, Trash2 } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import InputError from '@/components/input-error';
import { selectClass } from '@/components/itinerary-settings-fields';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import type { Point } from '@/hooks/use-place-dots';
import { groupColor } from '@/hooks/use-place-finder';
import type {
    ListedPlace,
    NewPlace,
    PlaceFinder,
} from '@/hooks/use-place-finder';
import { parseCoordinates } from '@/lib/coordinates';
import { formatDistance } from '@/lib/format';
import { canSearchPlaces, searchPlaces } from '@/lib/geocode';
import type { FoundPlace } from '@/lib/geocode';
import { poiGroups } from '@/lib/itinerary';
import { readMapLink } from '@/lib/map-link';
import { kindFor, stopKinds } from '@/lib/stops';
import { cn } from '@/lib/utils';
import type { NearbyPlace, StopKind } from '@/types';

const SHOWN = 30;

/** Guarda um sítio; `onDone` recebe o erro, ou null se ficou guardado. */
export type AddPlace = (
    place: NewPlace,
    onDone: (error: string | null) => void,
) => void;

type Props = {
    listed: ListedPlace[];
    finder: PlaceFinder;
    /** Sem isto, a lista é só para ver. */
    onAdd?: AddPlace;
    /** Centro do trilho: as pesquisas mostram primeiro o que fica perto. */
    near: Point;
    /** Onde se procura, ex.: "do Dia 2". */
    where: string;
    empty: string;
    /** Quem vê a lista. */
    note?: string;
    className?: string;
};

/**
 * Lista de pontos de interesse que se abre e fecha: carregar num mostra-o no
 * mapa. Juntam-se procurando perto do trilho, ou à mão.
 */
export function PlacesPanel({
    listed,
    finder,
    onAdd,
    near,
    where,
    empty,
    note,
    className,
}: Props) {
    const [open, setOpen] = useState(true);
    const { mode, setMode } = finder;
    const sections = [...new Set(listed.map((p) => p.section ?? ''))];

    return (
        <Collapsible
            open={open}
            onOpenChange={(next) => {
                setOpen(next);

                if (!next) {
                    setMode('closed');
                }
            }}
            className={cn('rounded-2xl border bg-card', className)}
        >
            <div className="flex items-center gap-2 p-2">
                <CollapsibleTrigger className="group flex min-h-11 min-w-0 flex-1 items-center gap-2 rounded-xl px-2 text-left hover:bg-accent">
                    <ChevronDown className="size-4 shrink-0 transition-transform group-data-[state=closed]:-rotate-90" />
                    <span className="font-semibold">Pontos de interesse</span>
                    <span className="rounded-full bg-accent px-2 text-xs font-semibold">
                        {listed.length}
                    </span>
                </CollapsibleTrigger>
                {onAdd && (
                    <Button
                        type="button"
                        size="sm"
                        aria-label={
                            mode === 'closed'
                                ? 'Adicionar pontos de interesse'
                                : undefined
                        }
                        variant={mode === 'closed' ? 'default' : 'outline'}
                        onClick={() => {
                            setOpen(true);
                            setMode(mode === 'closed' ? 'search' : 'closed');
                        }}
                    >
                        {mode === 'closed' ? (
                            <>
                                <Plus /> Adicionar
                            </>
                        ) : (
                            'Fechar'
                        )}
                    </Button>
                )}
            </div>

            <CollapsibleContent className="flex flex-col gap-3 px-3 pb-3">
                {listed.length === 0 ? (
                    mode === 'closed' && (
                        <p className="px-1 text-sm text-muted-foreground">
                            {empty}
                        </p>
                    )
                ) : (
                    <div className="max-h-72 overflow-y-auto">
                        {sections.map((section) => (
                            <div key={section}>
                                {section && (
                                    <p className="px-2 pt-2 text-xs font-semibold text-muted-foreground">
                                        {section}
                                    </p>
                                )}
                                <ul>
                                    {listed
                                        .filter(
                                            (p) =>
                                                (p.section ?? '') === section,
                                        )
                                        .map((place) => (
                                            <ListedRow
                                                key={place.key}
                                                place={place}
                                                finder={finder}
                                            />
                                        ))}
                                </ul>
                            </div>
                        ))}
                    </div>
                )}
                {note && listed.length > 0 && mode === 'closed' && (
                    <p className="px-1 text-xs text-muted-foreground">{note}</p>
                )}

                {onAdd && mode !== 'closed' && (
                    <section className="flex flex-col gap-3 border-t pt-3">
                        <div className="flex gap-1.5" role="group">
                            <ModeButton
                                pressed={mode === 'search'}
                                onClick={() => setMode('search')}
                            >
                                <Search className="size-4" /> Procurar
                            </ModeButton>
                            <ModeButton
                                pressed={mode === 'manual'}
                                onClick={() => setMode('manual')}
                            >
                                <MapPin className="size-4" /> Link ou
                                coordenadas
                            </ModeButton>
                        </div>
                        {mode === 'search' ? (
                            <SearchPlaces
                                listed={listed}
                                finder={finder}
                                near={near}
                                where={where}
                                onAdd={onAdd}
                            />
                        ) : (
                            <ManualPlace
                                finder={finder}
                                near={near}
                                onAdd={onAdd}
                            />
                        )}
                    </section>
                )}
            </CollapsibleContent>
        </Collapsible>
    );
}

function ModeButton({
    pressed,
    onClick,
    children,
}: {
    pressed: boolean;
    onClick: () => void;
    children: React.ReactNode;
}) {
    return (
        <button
            type="button"
            aria-pressed={pressed}
            onClick={onClick}
            className={cn(
                'flex min-h-10 flex-auto items-center justify-center gap-1.5 rounded-full border px-3 text-sm font-semibold whitespace-nowrap',
                pressed
                    ? 'border-forest bg-forest text-white'
                    : 'text-muted-foreground hover:text-foreground',
            )}
        >
            {children}
        </button>
    );
}

function ListedRow({
    place,
    finder,
}: {
    place: ListedPlace;
    finder: PlaceFinder;
}) {
    const located = place.lat !== null;

    return (
        <li
            className={cn(
                'flex items-center rounded-lg',
                finder.focus?.key === place.key &&
                    'bg-caminho/20 ring-1 ring-caminho ring-inset',
            )}
        >
            <PlaceButton
                name={place.name}
                detail={
                    located
                        ? place.detail
                        : `${place.detail} · sem local no mapa`
                }
                color={place.color}
                disabled={!located}
                onClick={() => finder.show(place)}
            />
            {place.href && (
                <Link
                    href={place.href}
                    className="px-2 text-xs font-semibold text-forest hover:underline"
                >
                    Ficha
                </Link>
            )}
            {place.remove && (
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    aria-label={`Tirar ${place.name} da lista`}
                    onClick={() => {
                        if (finder.focus?.key === place.key) {
                            finder.show(null);
                        }

                        place.remove?.();
                    }}
                >
                    <Trash2 />
                </Button>
            )}
        </li>
    );
}

/** O nome de um sítio: carregar mostra-o no mapa. */
function PlaceButton({
    name,
    detail,
    color,
    disabled,
    onClick,
}: {
    name: string;
    detail: string;
    color: string;
    disabled?: boolean;
    onClick: () => void;
}) {
    return (
        <button
            type="button"
            disabled={disabled}
            title={disabled ? undefined : 'Mostrar no mapa'}
            onClick={onClick}
            className="flex min-h-11 min-w-0 flex-1 items-center gap-2 rounded-lg px-2 py-1 text-left text-sm enabled:hover:bg-accent"
        >
            <span
                className="size-2.5 shrink-0 rounded-full"
                style={{ background: color }}
            />
            <span className="min-w-0">
                <span className="block truncate font-medium">{name}</span>
                <span className="block truncate text-xs text-muted-foreground">
                    {detail}
                </span>
            </span>
        </button>
    );
}

function SearchPlaces({
    listed,
    finder,
    near,
    where,
    onAdd,
}: {
    listed: ListedPlace[];
    finder: PlaceFinder;
    near: Point;
    where: string;
    onAdd: AddPlace;
}) {
    const { nearby, status, group, setGroup, focus } = finder;
    const [text, setText] = useState('');
    const [all, setAll] = useState(false);
    const [saving, setSaving] = useState<string | null>(null);
    const [error, setError] = useState<string | null>(null);
    const elsewhere = usePlaceSearch(text, near);

    // Escolhido no mapa: traz a linha à vista.
    const focused = useRef<HTMLLIElement>(null);
    const focusKey = focus?.key;
    useEffect(() => {
        focused.current?.scrollIntoView({ block: 'nearest' });
    }, [focusKey]);

    const query = plain(text.trim());
    const matching = nearby.filter((p) =>
        plain(`${p.name} ${p.category}`).includes(query),
    );
    const places = matching.filter((p) => group === null || p.group === group);
    const shown = all
        ? places
        : places.filter((p, i) => i < SHOWN || p.key === focusKey);

    const isListed = (place: NearbyPlace) =>
        listed.some((p) =>
            place.poi_id !== null
                ? p.poiId === place.poi_id
                : p.name === place.name && p.lat === place.lat,
        );
    const add = (key: string, place: NewPlace) => {
        setSaving(key);
        setError(null);
        onAdd(place, (problem) => {
            setSaving(null);
            setError(problem);
        });
    };

    return (
        <div className="flex flex-col gap-2">
            <Input
                type="search"
                aria-label={`Procurar sítios perto ${where}`}
                placeholder="Café, fonte, nome de um sítio ou terra"
                className="h-11"
                value={text}
                onChange={(e) => setText(e.target.value)}
            />
            <div className="flex flex-wrap gap-1" role="group">
                <GroupChip
                    label="Todos"
                    count={matching.length}
                    color="#1e4634"
                    pressed={group === null}
                    onClick={() => setGroup(null)}
                />
                {poiGroups.map((g) => (
                    <GroupChip
                        key={g.key}
                        label={g.label}
                        count={matching.filter((p) => p.group === g.key).length}
                        color={g.color}
                        pressed={group === g.key}
                        onClick={() => setGroup(g.key)}
                    />
                ))}
            </div>

            {(status === 'loading' || status === 'searching') && (
                <p
                    role="status"
                    className="flex items-center gap-2 text-sm text-muted-foreground"
                >
                    <Spinner />
                    {status === 'loading'
                        ? 'A ver o que há perto…'
                        : 'A procurar no OpenStreetMap, pode demorar um pouco…'}
                </p>
            )}
            {status === 'failed' && (
                <p className="flex flex-wrap items-center gap-2 rounded-lg bg-caminho/10 p-2 text-sm">
                    <span className="flex-1">
                        O OpenStreetMap não respondeu, por isso podem faltar
                        sítios. Continuamos a tentar: volta daqui a uns minutos.
                    </span>
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={finder.retry}
                    >
                        Tentar outra vez
                    </Button>
                </p>
            )}
            {error && <InputError message={error} />}

            <ul className="max-h-80 overflow-y-auto">
                {shown.map((place) => (
                    <li
                        key={place.key}
                        ref={place.key === focusKey ? focused : undefined}
                        className={cn(
                            'flex items-center gap-1 rounded-lg',
                            place.key === focusKey &&
                                'bg-caminho/20 ring-1 ring-caminho ring-inset',
                        )}
                    >
                        <PlaceButton
                            name={place.name}
                            detail={[
                                place.category,
                                placeDistance(place.at_m, place.away_m),
                                place.stamps && 'carimba',
                                place.pending && 'proposta tua',
                            ]
                                .filter(Boolean)
                                .join(' · ')}
                            color={groupColor(place.group)}
                            onClick={() => finder.show(place)}
                        />
                        {isListed(place) ? (
                            <span className="flex items-center gap-1 px-2 text-xs font-semibold text-forest">
                                <Check className="size-4" /> Na lista
                            </span>
                        ) : (
                            <AddButton
                                name={place.name}
                                busy={saving === place.key}
                                onClick={() =>
                                    add(place.key, {
                                        kind: kindFor(place.group).kind,
                                        ...(place.poi_id !== null
                                            ? { poi_id: place.poi_id }
                                            : {
                                                  name: place.name,
                                                  lat: place.lat,
                                                  lon: place.lon,
                                              }),
                                    })
                                }
                            />
                        )}
                    </li>
                ))}
                {shown.length < places.length && (
                    <li>
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            onClick={() => setAll(true)}
                        >
                            Mostrar todos ({places.length})
                        </Button>
                    </li>
                )}
                {elsewhere.length > 0 && (
                    <li className="px-2 pt-2 text-xs font-semibold text-muted-foreground">
                        Noutros sítios do mapa
                    </li>
                )}
                {elsewhere.map((place, i) => {
                    const key = `f${place.lat},${place.lon},${i}`;

                    return (
                        <li key={key} className="flex items-center gap-1">
                            <PlaceButton
                                name={place.name}
                                detail={place.detail}
                                color="#17211b"
                                onClick={() => finder.show({ ...place, key })}
                            />
                            {listed.some(
                                (p) =>
                                    p.name === place.name &&
                                    p.lat !== null &&
                                    Math.abs(p.lat - place.lat) < 1e-5,
                            ) ? (
                                <span className="flex items-center gap-1 px-2 text-xs font-semibold text-forest">
                                    <Check className="size-4" /> Na lista
                                </span>
                            ) : (
                                <AddButton
                                    name={place.name}
                                    busy={saving === key}
                                    onClick={() =>
                                        add(key, {
                                            kind: group
                                                ? kindFor(group).kind
                                                : 'visit',
                                            name: place.name,
                                            lat: place.lat,
                                            lon: place.lon,
                                        })
                                    }
                                />
                            )}
                        </li>
                    );
                })}
            </ul>
            {status === 'ready' &&
                places.length === 0 &&
                elsewhere.length === 0 && (
                    <p className="text-sm text-muted-foreground">
                        {query
                            ? 'Nada com esse nome. '
                            : `Não conhecemos nada destes a menos de 1 km ${where}. `}
                        <button
                            type="button"
                            className="font-semibold text-forest hover:underline"
                            onClick={() => finder.setMode('manual')}
                        >
                            Junta-o com um link ou coordenadas
                        </button>
                        .
                    </p>
                )}
            <p className="text-xs text-muted-foreground">
                A menos de 1 km {where}. Dados do james e ©{' '}
                <a
                    href="https://www.openstreetmap.org/copyright"
                    target="_blank"
                    rel="noreferrer"
                    className="underline"
                >
                    OpenStreetMap
                </a>
                .
            </p>
        </div>
    );
}

function GroupChip({
    label,
    count,
    color,
    pressed,
    onClick,
}: {
    label: string;
    count: number;
    color: string;
    pressed: boolean;
    onClick: () => void;
}) {
    return (
        <button
            type="button"
            aria-pressed={pressed}
            onClick={onClick}
            className={cn(
                'flex min-h-9 items-center gap-1.5 rounded-full border px-3 text-xs font-semibold',
                pressed ? 'text-white' : 'text-muted-foreground',
            )}
            style={
                pressed ? { background: color, borderColor: color } : undefined
            }
        >
            {label}
            <span className="font-normal">{count}</span>
        </button>
    );
}

function AddButton({
    name,
    busy,
    onClick,
}: {
    name: string;
    busy: boolean;
    onClick: () => void;
}) {
    return (
        <Button
            type="button"
            size="sm"
            variant="outline"
            disabled={busy}
            aria-label={`Juntar ${name}`}
            onClick={onClick}
        >
            {busy ? <Spinner /> : <Plus />} Juntar
        </Button>
    );
}

/** À mão: um link de mapa, coordenadas, ou um nome e um clique no mapa. */
function ManualPlace({
    finder,
    near,
    onAdd,
}: {
    finder: PlaceFinder;
    near: Point;
    onAdd: AddPlace;
}) {
    const { point, setPoint, show } = finder;
    const [source, setSource] = useState('');
    const [name, setName] = useState('');
    const [kind, setKind] = useState<StopKind>('visit');
    const [link, setLink] = useState<'reading' | 'no-place' | 'failed' | null>(
        null,
    );
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const suggestions = usePlaceSearch(point ? '' : name, near);
    const reading = useRef(0);

    const locate = (at: Point, label: string) => {
        setPoint(at);
        show({ ...at, key: 'manual', name: label });
    };

    const read = (text: string) => {
        setSource(text);
        setLink(null);
        setError(null);
        const turn = ++reading.current;
        const at = parseCoordinates(text);

        if (at) {
            locate(at, name || 'Aqui');

            return;
        }

        const url = text.match(/https:\/\/\S+/)?.[0];

        if (!url) {
            return;
        }

        setLink('reading');
        setPoint(null);
        show(null);
        readMapLink(url)
            .then((place) => {
                // Entretanto colou-se outro.
                if (turn !== reading.current) {
                    return;
                }

                setName(place.name ?? '');

                if (place.lat !== null && place.lon !== null) {
                    setLink(null);
                    locate(
                        { lat: place.lat, lon: place.lon },
                        place.name ?? 'Aqui',
                    );
                } else {
                    setLink('no-place');
                }
            })
            .catch(() => {
                if (turn === reading.current) {
                    setLink('failed');
                }
            });
    };

    const unreadable =
        link === null &&
        source.trim() !== '' &&
        !/https:\/\/\S+/.test(source) &&
        parseCoordinates(source) === null;

    return (
        <form
            className="flex flex-col gap-3 text-sm"
            onSubmit={(e) => {
                e.preventDefault();

                if (!point) {
                    setError('Falta o local: carrega no mapa para o marcar.');

                    return;
                }

                setSaving(true);
                setError(null);
                onAdd({ kind, name: name.trim(), ...point }, (problem) => {
                    setSaving(false);
                    setError(problem);

                    if (problem === null) {
                        reading.current++;
                        setSource('');
                        setName('');
                        setLink(null);
                        setPoint(null);
                        show(null);
                    }
                });
            }}
        >
            <label className="flex flex-col gap-1 font-medium">
                Link do Google Maps ou coordenadas
                <Input
                    className="h-11 font-normal"
                    placeholder="https://maps.app.goo.gl/… ou 41.7326, -8.2615"
                    autoComplete="off"
                    value={source}
                    onChange={(e) => read(e.target.value)}
                />
            </label>
            {link === 'reading' && (
                <p role="status" className="flex items-center gap-2">
                    <Spinner /> A ler o link…
                </p>
            )}
            {link === 'failed' && (
                <InputError message="Não consegui ler esse link. Escreve o nome e marca o local no mapa." />
            )}
            {unreadable && (
                <p className="text-muted-foreground">
                    Cola um link que comece por https:// ou escreve a latitude e
                    a longitude, por esta ordem.
                </p>
            )}

            <label className="flex flex-col gap-1 font-medium">
                Nome
                <Input
                    className="h-11 font-normal"
                    required
                    maxLength={200}
                    placeholder="Ex.: Parque de merendas"
                    value={name}
                    onChange={(e) => setName(e.target.value)}
                />
            </label>

            {!point && suggestions.length > 0 && (
                <div>
                    <p className="font-medium">É algum destes?</p>
                    <ul>
                        {suggestions.map((place, i) => (
                            <li key={`${place.lat},${place.lon},${i}`}>
                                <PlaceButton
                                    name={place.name}
                                    detail={place.detail}
                                    color="#17211b"
                                    onClick={() => locate(place, place.name)}
                                />
                            </li>
                        ))}
                    </ul>
                </div>
            )}

            <p
                className={cn(
                    'flex items-start gap-1.5 rounded-lg p-2',
                    point ? 'bg-forest/10' : 'bg-caminho/10',
                )}
            >
                <MapPin className="mt-0.5 size-4 shrink-0" />
                {point
                    ? `Local marcado: ${point.lat.toFixed(5)}, ${point.lon.toFixed(5)}. Carrega no mapa para o corrigir.`
                    : link === 'no-place'
                      ? 'Este link só traz o nome, não o local. Carrega no mapa onde fica.'
                      : 'Também podes carregar no mapa para marcar o local.'}
            </p>

            <label className="flex flex-col gap-1 font-medium">
                Para quê
                <select
                    className={cn(selectClass, 'h-11 font-normal')}
                    value={kind}
                    onChange={(e) => setKind(e.target.value as StopKind)}
                >
                    {stopKinds.map((k) => (
                        <option key={k.kind} value={k.kind}>
                            {k.title}
                        </option>
                    ))}
                </select>
            </label>

            {error && <InputError message={error} />}
            <Button disabled={saving || link === 'reading'}>
                {saving ? <Spinner /> : <Plus />} Juntar à lista
            </Button>
        </form>
    );
}

/** Terras, moradas e sítios com este nome, os mais perto primeiro. */
function usePlaceSearch(text: string, near: Point): FoundPlace[] {
    const [found, setFound] = useState<{ query: string; list: FoundPlace[] }>({
        query: '',
        list: [],
    });
    const query = text.trim();
    const { lat, lon } = near;

    useEffect(() => {
        if (!canSearchPlaces || query.length < 3) {
            return;
        }

        const controller = new AbortController();
        const search = (words: string) =>
            searchPlaces(words, { lat, lon }, controller.signal, {
                pois: true,
            });
        const timer = setTimeout(() => {
            // "S. Sebastião da Geira - Parque de Merendas": sem resultados, só o início.
            const start = query.split(/\s[-–|]\s/)[0];
            search(query)
                .then((list) =>
                    list.length === 0 && start !== query ? search(start) : list,
                )
                .then((list) => setFound({ query, list }))
                // A lista do trilho e o mapa continuam a servir.
                .catch(() => undefined);
        }, 400);

        return () => {
            clearTimeout(timer);
            controller.abort();
        };
    }, [query, lat, lon]);

    return found.query === query && query.length >= 3 ? found.list : [];
}

/** "km 5,6", e a que distância do trilho, se não for mesmo ao lado. */
export function placeDistance(
    atM: number | null,
    awayM: number | null,
): string | null {
    if (atM === null) {
        return null;
    }

    const at = `km ${(atM / 1000).toFixed(1).replace('.', ',')}`;

    return awayM !== null && awayM > 200
        ? `${at}, a ${formatDistance(awayM)} do trilho`
        : at;
}

function plain(text: string): string {
    return text
        .normalize('NFD')
        .replace(/\p{Diacritic}/gu, '')
        .toLowerCase();
}
