import { MapPin, Search } from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';
import { Input } from '@/components/ui/input';
import { canSearchPlaces, searchPlaces } from '@/lib/geocode';
import type { FoundPlace } from '@/lib/geocode';
import { cn } from '@/lib/utils';

/** Localidade onde acaba uma etapa do Caminho. */
export type RoutePlace = { name: string; distance_m: number };

type Props = {
    id: string;
    value: string;
    places: RoutePlace[];
    near: { lat: number; lon: number };
    onPickRoute: (place: RoutePlace) => void;
    onPickElsewhere: (place: FoundPlace) => void;
};

const plain = (text: string) =>
    text
        .normalize('NFD')
        .replace(/\p{Diacritic}/gu, '')
        .toLowerCase();

/**
 * Escolher uma terra: as localidades do Caminho aparecem logo; ao escrever,
 * juntam-se outras terras, mesmo longe do Caminho.
 */
export function PlacePicker({
    id,
    value,
    places,
    near,
    onPickRoute,
    onPickElsewhere,
}: Props) {
    const listId = useId();
    const [text, setText] = useState<string | null>(null);
    const [found, setFound] = useState<FoundPlace[]>([]);
    const [failed, setFailed] = useState(false);
    const [active, setActive] = useState(0);
    const nearRef = useRef(near);
    nearRef.current = near;

    const open = text !== null;
    const query = (text ?? '').trim();
    const onRoute = places.filter((p) => plain(p.name).includes(plain(query)));
    const elsewhere = query.length < 3 ? [] : found;
    const options = [
        ...onRoute.map((place) => ({
            key: `r${place.distance_m}`,
            name: place.name,
            detail: `No Caminho, km ${formatKm(place.distance_m)}`,
            pick: () => onPickRoute(place),
        })),
        ...elsewhere.map((place, i) => ({
            key: `f${i}`,
            name: place.name,
            detail: place.detail,
            pick: () => onPickElsewhere(place),
        })),
    ];

    useEffect(() => {
        setActive(0);
        setFailed(false);

        if (!canSearchPlaces || query.length < 3) {
            setFound([]);

            return;
        }

        const controller = new AbortController();
        const timer = setTimeout(() => {
            searchPlaces(query, nearRef.current, controller.signal)
                .then(setFound)
                .catch(() => {
                    if (!controller.signal.aborted) {
                        setFound([]);
                        setFailed(true);
                    }
                });
        }, 300);

        return () => {
            clearTimeout(timer);
            controller.abort();
        };
    }, [query]);

    const choose = (index: number) => {
        options[index]?.pick();
        setText(null);
    };

    return (
        <div className="relative">
            <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
            <Input
                id={id}
                role="combobox"
                aria-expanded={open}
                aria-controls={listId}
                aria-activedescendant={
                    open && options[active] ? `${listId}-${active}` : undefined
                }
                autoComplete="off"
                className="h-11 bg-card pl-9"
                value={text ?? value}
                placeholder={
                    canSearchPlaces
                        ? 'Escreve uma terra'
                        : 'Escolhe uma localidade do Caminho'
                }
                onFocus={() => setText('')}
                onBlur={() => setText(null)}
                onChange={(e) => setText(e.target.value)}
                onKeyDown={(e) => {
                    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                        e.preventDefault();
                        const step = e.key === 'ArrowDown' ? 1 : -1;
                        setText((t) => t ?? '');
                        setActive((i) =>
                            Math.max(0, Math.min(options.length - 1, i + step)),
                        );
                    } else if (e.key === 'Enter' && open) {
                        e.preventDefault();
                        choose(active);
                    } else if (e.key === 'Escape') {
                        setText(null);
                    }
                }}
            />
            {open && (
                <ul
                    id={listId}
                    role="listbox"
                    className="absolute z-20 mt-1 max-h-72 w-full overflow-auto rounded-xl border bg-card p-1 shadow-lg"
                >
                    {options.map((option, i) => (
                        <li
                            key={option.key}
                            id={`${listId}-${i}`}
                            role="option"
                            aria-selected={i === active}
                            // Antes do blur do campo, que fecha a lista.
                            onMouseDown={(e) => {
                                e.preventDefault();
                                choose(i);
                                (
                                    document.activeElement as HTMLElement | null
                                )?.blur();
                            }}
                            onMouseEnter={() => setActive(i)}
                            className={cn(
                                'flex min-h-11 cursor-pointer items-center gap-2 rounded-lg px-2 py-1.5 text-sm',
                                i === active && 'bg-accent',
                            )}
                        >
                            <MapPin className="size-4 shrink-0 text-forest" />
                            <span className="min-w-0">
                                <span className="block truncate font-semibold">
                                    {option.name}
                                </span>
                                <span className="block truncate text-xs text-muted-foreground">
                                    {option.detail}
                                </span>
                            </span>
                        </li>
                    ))}
                    {(options.length === 0 || failed) && (
                        <li className="px-2 py-3 text-sm text-muted-foreground">
                            {failed
                                ? 'A pesquisa de terras não respondeu. Podes marcar o sítio no mapa.'
                                : 'Nada com esse nome. Podes marcar o sítio no mapa.'}
                        </li>
                    )}
                </ul>
            )}
        </div>
    );
}

function formatKm(distance: number): string {
    return String(Math.round(distance / 1000));
}
