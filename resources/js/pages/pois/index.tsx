import { Head, Link, usePage } from '@inertiajs/react';
import { MapPin, Plus } from 'lucide-react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import PoiController from '@/actions/App/Http/Controllers/PoiController';
import { ExploreTabs } from '@/components/explore-tabs';
import { PoiMap } from '@/components/poi-map';
import { Button } from '@/components/ui/button';
import { poiGroups } from '@/lib/itinerary';
import { groupOf, statusLabels } from '@/lib/pois';
import { cn } from '@/lib/utils';
import { explore } from '@/routes';
import type { Bbox, PoiCategory, PoiFeature, PoiGroup } from '@/types';

type Props = {
    categories: PoiCategory[];
    focus: { lat: number; lon: number } | null;
};

export default function PoisIndex({ categories, focus }: Props) {
    const { auth } = usePage().props;
    const [pois, setPois] = useState<PoiFeature[]>([]);
    const [groups, setGroups] = useState<PoiGroup[]>(
        poiGroups.map((g) => g.key),
    );
    const [category, setCategory] = useState('');
    const [selectedId, setSelectedId] = useState<number | null>(null);
    const [center, setCenter] = useState(focus ? { ...focus, zoom: 13 } : null);
    const [loading, setLoading] = useState(false);

    const timer = useRef<ReturnType<typeof setTimeout>>(undefined);
    const onViewChange = useCallback((bbox: Bbox) => {
        clearTimeout(timer.current);
        timer.current = setTimeout(async () => {
            setLoading(true);
            const response = await fetch(
                PoiController.map.url({
                    query: { bbox: bbox.map((n) => n.toFixed(5)).join(',') },
                }),
                { headers: { Accept: 'application/json' } },
            );
            setLoading(false);

            if (response.ok) {
                setPois(
                    ((await response.json()) as { features: PoiFeature[] })
                        .features,
                );
            }
        }, 250);
    }, []);
    useEffect(() => () => clearTimeout(timer.current), []);

    const visible = useMemo(
        () =>
            pois
                .filter((p) =>
                    // "Carimbo" mostra todos os sítios que carimbam a credencial.
                    category === 'carimbo'
                        ? p.properties.category === 'carimbo' ||
                          p.properties.stamps
                        : groups.includes(p.properties.group) &&
                          (!category || p.properties.category === category),
                )
                .sort((a, b) =>
                    a.properties.name.localeCompare(b.properties.name, 'pt'),
                ),
        [pois, groups, category],
    );
    const selected = pois.find((p) => p.id === selectedId) ?? null;
    const counts = Object.fromEntries(
        poiGroups.map((g) => [
            g.key,
            pois.filter((p) => p.properties.group === g.key).length,
        ]),
    );

    const toggle = (key: PoiGroup) =>
        setGroups((current) =>
            current.includes(key)
                ? current.filter((k) => k !== key)
                : [...current, key],
        );

    const select = (poi: PoiFeature) => {
        setSelectedId(poi.id);
        setCenter({
            lon: poi.geometry.coordinates[0],
            lat: poi.geometry.coordinates[1],
            zoom: 15,
        });
    };

    return (
        <>
            <Head title="Explorar sítios" />

            <div className="flex h-[calc(100svh-8rem)] flex-col md:h-[calc(100svh-4rem)] lg:flex-row">
                <aside className="flex w-full shrink-0 flex-col gap-3 overflow-hidden border-b p-4 lg:w-96 lg:border-r lg:border-b-0">
                    <h1 className="font-display text-3xl font-bold">
                        Explorar
                    </h1>
                    <ExploreTabs active="sitios" />
                    <div className="flex items-center justify-between gap-2">
                        <p className="text-muted-foreground">
                            Onde dormir, comer, beber e o que ver.
                        </p>
                        {auth.user && (
                            <Button asChild size="sm">
                                <Link href={PoiController.create()}>
                                    <Plus /> Juntar sítio
                                </Link>
                            </Button>
                        )}
                    </div>

                    <div className="flex flex-wrap gap-1.5">
                        {poiGroups.map((g) => {
                            const on = groups.includes(g.key);

                            return (
                                <button
                                    key={g.key}
                                    type="button"
                                    aria-pressed={on}
                                    onClick={() => toggle(g.key)}
                                    className={cn(
                                        'flex items-center gap-1.5 rounded-full border px-3 py-1 text-sm font-semibold transition',
                                        on ? 'text-white' : 'bg-transparent',
                                    )}
                                    style={
                                        on
                                            ? {
                                                  background: g.color,
                                                  borderColor: g.color,
                                              }
                                            : { color: g.color }
                                    }
                                >
                                    {g.label}
                                    <span className="text-xs opacity-80">
                                        {counts[g.key] ?? 0}
                                    </span>
                                </button>
                            );
                        })}
                    </div>

                    <select
                        value={category}
                        onChange={(e) => setCategory(e.target.value)}
                        className="h-9 w-full rounded-md border bg-transparent px-3 text-sm"
                        aria-label="Categoria"
                    >
                        <option value="">Todas as categorias</option>
                        {poiGroups.map((g) => (
                            <optgroup key={g.key} label={g.label}>
                                {categories
                                    .filter((c) => c.group === g.key)
                                    .map((c) => (
                                        <option key={c.slug} value={c.slug}>
                                            {c.name}
                                        </option>
                                    ))}
                            </optgroup>
                        ))}
                    </select>

                    {selected && (
                        <div className="rounded-xl border-2 border-caminho bg-card p-3">
                            <span
                                className="text-xs font-bold uppercase"
                                style={{
                                    color: groupOf(selected.properties.group)
                                        .color,
                                }}
                            >
                                {selected.properties.category_name}
                                {selected.properties.stamps &&
                                    ' · carimba a credencial'}
                            </span>
                            <p className="font-display text-lg font-bold">
                                {selected.properties.name}
                            </p>
                            {selected.properties.description && (
                                <p className="line-clamp-3 text-sm text-muted-foreground">
                                    {selected.properties.description}
                                </p>
                            )}
                            <Link
                                href={PoiController.show(selected.id)}
                                className="mt-1 inline-block text-sm font-semibold text-forest hover:underline"
                            >
                                Ver ficha, avaliações e como chegar →
                            </Link>
                        </div>
                    )}

                    <p className="text-xs text-muted-foreground">
                        {loading
                            ? 'A carregar…'
                            : `${visible.length} ${visible.length === 1 ? 'sítio' : 'sítios'} nesta zona do mapa`}
                    </p>

                    <ul className="-mx-1 flex-1 space-y-1 overflow-y-auto px-1">
                        {visible.slice(0, 200).map((poi) => (
                            <li key={poi.id}>
                                <button
                                    type="button"
                                    onClick={() => select(poi)}
                                    className={cn(
                                        'flex w-full items-start gap-2 rounded-lg p-2 text-left text-sm hover:bg-muted',
                                        poi.id === selectedId && 'bg-muted',
                                    )}
                                >
                                    <MapPin
                                        className="mt-0.5 size-4 shrink-0"
                                        style={{
                                            color: groupOf(poi.properties.group)
                                                .color,
                                        }}
                                    />
                                    <span className="min-w-0 flex-1">
                                        <span className="block truncate font-medium">
                                            {poi.properties.name}
                                        </span>
                                        <span className="text-xs text-muted-foreground">
                                            {poi.properties.category_name}
                                        </span>
                                    </span>
                                    {poi.properties.status !== 'approved' && (
                                        <span
                                            className={cn(
                                                'rounded px-1.5 py-0.5 text-[10px] font-semibold',
                                                statusLabels[
                                                    poi.properties.status
                                                ].className,
                                            )}
                                        >
                                            Proposta tua
                                        </span>
                                    )}
                                </button>
                            </li>
                        ))}
                        {!loading && visible.length === 0 && (
                            <li className="p-2 text-sm text-muted-foreground">
                                Nada nesta zona. Mexe o mapa
                                {auth.user ? ' ou junta um sítio novo.' : '.'}
                            </li>
                        )}
                    </ul>
                </aside>

                <PoiMap
                    className="relative min-h-80 flex-1"
                    pois={
                        category
                            ? pois.filter(
                                  (p) => p.properties.category === category,
                              )
                            : pois
                    }
                    groups={groups}
                    selectedId={selectedId}
                    center={center}
                    onViewChange={onViewChange}
                    onSelectPoi={(id) => setSelectedId(id)}
                />
            </div>
        </>
    );
}

PoisIndex.layout = {
    breadcrumbs: [
        { title: 'Explorar', href: explore() },
        { title: 'Sítios', href: PoiController.index() },
    ],
};
