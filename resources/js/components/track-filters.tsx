import { MapPin, Search, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Input } from '@/components/ui/input';
import { canSearchPlaces, searchPlaces } from '@/lib/geocode';
import type { FoundPlace } from '@/lib/geocode';
import { cn } from '@/lib/utils';
import type { SelectOption, TrackFilters } from '@/types';

export const NO_FILTERS: TrackFilters = {
    q: null,
    activity: null,
    distance: null,
    climb: null,
    near: null,
    place: null,
    mine: false,
    caminhos: true,
};

const DISTANCES: SelectOption[] = [
    { value: '-10', label: 'Até 10 km' },
    { value: '10-25', label: '10 a 25 km' },
    { value: '25-50', label: '25 a 50 km' },
    { value: '50-100', label: '50 a 100 km' },
    { value: '100-', label: 'Mais de 100 km' },
];

const CLIMBS: SelectOption[] = [
    { value: '-300', label: 'Até 300 m' },
    { value: '300-800', label: '300 a 800 m' },
    { value: '800-1500', label: '800 a 1500 m' },
    { value: '1500-', label: 'Mais de 1500 m' },
];

/** Centro do norte de Portugal e da Galiza: desempata terras com o mesmo nome. */
const NEAR = { lat: 41.7, lon: -8.4 };

type Props = {
    filters: TrackFilters;
    activityTypes: SelectOption[];
    /** Sem conta não há "Os meus". */
    canFilterMine: boolean;
    onChange: (changes: Partial<TrackFilters>) => void;
};

export function TrackFiltersForm({
    filters,
    activityTypes,
    canFilterMine,
    onChange,
}: Props) {
    return (
        <div className="flex shrink-0 flex-col gap-2">
            <TrackSearch
                // Um filtro novo (ou limpo) repõe o texto do campo.
                key={`${filters.q}|${filters.near}`}
                filters={filters}
                onChange={onChange}
            />

            <div className="grid grid-cols-3 gap-2">
                <FilterSelect
                    label="Atividade"
                    value={filters.activity}
                    options={activityTypes}
                    onChange={(activity) => onChange({ activity })}
                />
                <FilterSelect
                    label="Distância"
                    value={filters.distance}
                    options={DISTANCES}
                    onChange={(distance) => onChange({ distance })}
                />
                <FilterSelect
                    label="Subida"
                    value={filters.climb}
                    options={CLIMBS}
                    onChange={(climb) => onChange({ climb })}
                />
            </div>

            <div className="flex flex-wrap gap-2">
                {canFilterMine && (
                    <FilterToggle
                        pressed={filters.mine}
                        onClick={() => onChange({ mine: !filters.mine })}
                    >
                        Só os meus
                    </FilterToggle>
                )}
                <FilterToggle
                    pressed={!filters.caminhos}
                    onClick={() => onChange({ caminhos: !filters.caminhos })}
                >
                    Sem etapas dos Caminhos e GR
                </FilterToggle>
            </div>
        </div>
    );
}

/** Um campo para as duas coisas: Enter procura no nome; escolher uma terra procura à volta dela. */
function TrackSearch({
    filters,
    onChange,
}: Pick<Props, 'filters' | 'onChange'>) {
    const [text, setText] = useState(filters.q ?? '');
    const [open, setOpen] = useState(false);
    const [places, setPlaces] = useState<FoundPlace[]>([]);
    const query = text.trim();

    useEffect(() => {
        if (!open || !canSearchPlaces || query.length < 3) {
            setPlaces([]);

            return;
        }

        const controller = new AbortController();
        const timer = setTimeout(() => {
            searchPlaces(query, NEAR, controller.signal)
                .then(setPlaces)
                // Sem resposta das terras, continua a dar para procurar pelo nome.
                .catch(() => !controller.signal.aborted && setPlaces([]));
        }, 300);

        return () => {
            clearTimeout(timer);
            controller.abort();
        };
    }, [query, open]);

    if (filters.near) {
        return (
            <div className="flex h-10 items-center gap-2 rounded-md border border-forest bg-accent px-3 text-sm">
                <MapPin className="size-4 shrink-0" />
                <span className="min-w-0 flex-1 truncate">
                    A menos de 10 km de{' '}
                    <strong>{filters.place ?? 'um sítio'}</strong>
                </span>
                <button
                    type="button"
                    aria-label="Tirar a zona"
                    onClick={() => onChange({ near: null, place: null })}
                    className="cursor-pointer p-1"
                >
                    <X className="size-4" />
                </button>
            </div>
        );
    }

    const searchName = () => {
        setOpen(false);
        onChange({ q: query || null });
    };

    return (
        <form
            className="relative"
            onSubmit={(e) => {
                e.preventDefault();
                searchName();
            }}
        >
            <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
            <Input
                aria-label="Procurar por nome ou terra"
                autoComplete="off"
                enterKeyHint="search"
                className="h-10 bg-card px-9"
                placeholder="Nome do trilho ou terra"
                value={text}
                onChange={(e) => {
                    setText(e.target.value);
                    setOpen(true);
                }}
                onKeyDown={(e) => e.key === 'Escape' && setOpen(false)}
                onBlur={(e) => {
                    if (
                        !e.currentTarget.form?.contains(
                            e.relatedTarget as Node | null,
                        )
                    ) {
                        setOpen(false);
                    }
                }}
            />
            {text !== '' && (
                <button
                    type="button"
                    aria-label="Limpar a pesquisa"
                    onClick={() => {
                        setText('');
                        setOpen(false);

                        if (filters.q) {
                            onChange({ q: null });
                        }
                    }}
                    className="absolute top-1/2 right-2 -translate-y-1/2 cursor-pointer p-1 text-muted-foreground"
                >
                    <X className="size-4" />
                </button>
            )}
            {open && query !== '' && (
                <ul className="absolute z-20 mt-1 max-h-72 w-full overflow-auto rounded-xl border bg-card p-1 text-sm shadow-lg">
                    <li>
                        <button type="submit" className={optionClass}>
                            <Search className="size-4 shrink-0" />
                            <span className="min-w-0 truncate">
                                Trilhos com <strong>{query}</strong> no nome
                            </span>
                        </button>
                    </li>
                    {places.map((place) => (
                        <li key={`${place.lat},${place.lon},${place.name}`}>
                            <button
                                type="button"
                                className={optionClass}
                                onClick={() =>
                                    onChange({
                                        q: null,
                                        near: `${place.lat.toFixed(4)},${place.lon.toFixed(4)}`,
                                        place: place.name,
                                    })
                                }
                            >
                                <MapPin className="size-4 shrink-0 text-forest" />
                                <span className="min-w-0">
                                    <span className="block truncate font-medium">
                                        Perto de {place.name}
                                    </span>
                                    <span className="block truncate text-xs text-muted-foreground">
                                        {place.detail}
                                    </span>
                                </span>
                            </button>
                        </li>
                    ))}
                </ul>
            )}
        </form>
    );
}

const optionClass =
    'flex min-h-10 w-full cursor-pointer items-center gap-2 rounded-lg px-2 py-1.5 text-left hover:bg-accent focus-visible:bg-accent focus-visible:outline-none';

function FilterSelect({
    label,
    value,
    options,
    onChange,
}: {
    label: string;
    value: string | null;
    options: SelectOption[];
    onChange: (value: string | null) => void;
}) {
    return (
        <select
            aria-label={label}
            className={cn(
                'h-9 w-full min-w-0 rounded-md border px-2 text-sm',
                value ? 'border-forest bg-accent' : 'bg-transparent',
            )}
            value={value ?? ''}
            onChange={(e) => onChange(e.target.value || null)}
        >
            <option value="">{label}</option>
            {options.map((option) => (
                <option key={option.value} value={option.value}>
                    {option.label}
                </option>
            ))}
        </select>
    );
}

function FilterToggle({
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
                'cursor-pointer rounded-full border px-3 py-1 text-sm',
                pressed
                    ? 'border-forest bg-forest text-white'
                    : 'hover:bg-accent',
            )}
        >
            {children}
        </button>
    );
}
