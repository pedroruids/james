import { Head, Link, useForm } from '@inertiajs/react';
import { MapPin } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import PoiController from '@/actions/App/Http/Controllers/PoiController';
import { ResizableMapFrame } from '@/components/resizable-map-frame';
import InputError from '@/components/input-error';
import { PoiMap } from '@/components/poi-map';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { formatDate, poiGroups } from '@/lib/itinerary';
import { statusLabels } from '@/lib/pois';
import { cn } from '@/lib/utils';
import type { Bbox, PoiCategory, PoiFeature, PoiStatus } from '@/types';

type Props = {
    categories: PoiCategory[];
    myProposals: {
        id: number;
        name: string;
        category: string;
        status: PoiStatus;
        review_note: string | null;
        created_at: string | null;
    }[];
    isAdmin: boolean;
};

const selectClass = 'h-9 w-full rounded-md border bg-transparent px-3 text-sm';

export default function PoiCreate({ categories, myProposals, isAdmin }: Props) {
    const [nearby, setNearby] = useState<PoiFeature[]>([]);
    const form = useForm({
        poi_category_id: '',
        name: '',
        description: '',
        address: '',
        website: '',
        phone: '',
        lat: null as number | null,
        lon: null as number | null,
    });

    // POIs que já existem à volta, para evitar duplicados.
    const timer = useRef<ReturnType<typeof setTimeout>>(undefined);
    const onViewChange = useCallback((bbox: Bbox) => {
        clearTimeout(timer.current);
        timer.current = setTimeout(async () => {
            const response = await fetch(
                PoiController.map.url({
                    query: { bbox: bbox.map((n) => n.toFixed(5)).join(',') },
                }),
                { headers: { Accept: 'application/json' } },
            );

            if (response.ok) {
                setNearby(
                    ((await response.json()) as { features: PoiFeature[] })
                        .features,
                );
            }
        }, 250);
    }, []);
    useEffect(() => () => clearTimeout(timer.current), []);

    const marker =
        form.data.lat !== null && form.data.lon !== null
            ? { lat: form.data.lat, lon: form.data.lon }
            : null;

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        form.post(PoiController.store.url());
    };

    return (
        <>
            <Head title="Propor ponto de interesse" />

            <div className="grid gap-6 p-4 lg:grid-cols-[minmax(0,1fr)_420px]">
                <div className="space-y-3">
                    <div>
                        <h1 className="font-display text-2xl font-bold">
                            Propor ponto de interesse
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {isAdmin
                                ? 'És admin: o que juntares fica logo publicado.'
                                : 'Um albergue, uma fonte, um café, um miradouro… Fica visível para todos depois de aprovado.'}
                        </p>
                    </div>

                    <ResizableMapFrame
                        storageKey="poi-form"
                        defaultHeight="60vh"
                    >
                        <PoiMap
                            className="h-full overflow-hidden rounded-xl border"
                            pois={nearby}
                            marker={marker}
                            onViewChange={onViewChange}
                            onMapClick={({ lat, lon }) =>
                                form.setData((data) => ({ ...data, lat, lon }))
                            }
                        />
                        <p className="pointer-events-none absolute top-3 left-3 rounded-lg bg-background/95 px-3 py-2 text-sm shadow">
                            <MapPin className="mr-1 inline size-4" />
                            {marker
                                ? `${marker.lat.toFixed(5)}, ${marker.lon.toFixed(5)}`
                                : 'Clica no mapa onde fica o ponto.'}
                        </p>
                    </ResizableMapFrame>
                    <InputError message={form.errors.lat} />
                    <p className="text-xs text-muted-foreground">
                        Os pontos coloridos já existem: confirma que o teu não
                        está lá.
                    </p>
                </div>

                <div className="space-y-6">
                    <form
                        onSubmit={submit}
                        className="space-y-3 rounded-xl border bg-card p-4"
                    >
                        <div className="grid gap-1">
                            <Label htmlFor="category">Categoria</Label>
                            <select
                                id="category"
                                required
                                value={form.data.poi_category_id}
                                onChange={(e) =>
                                    form.setData(
                                        'poi_category_id',
                                        e.target.value,
                                    )
                                }
                                className={selectClass}
                            >
                                <option value="" disabled>
                                    Escolhe…
                                </option>
                                {poiGroups.map((g) => (
                                    <optgroup key={g.key} label={g.label}>
                                        {categories
                                            .filter((c) => c.group === g.key)
                                            .map((c) => (
                                                <option key={c.id} value={c.id}>
                                                    {c.name}
                                                </option>
                                            ))}
                                    </optgroup>
                                ))}
                            </select>
                            <InputError message={form.errors.poi_category_id} />
                        </div>

                        <div className="grid gap-1">
                            <Label htmlFor="name">Nome</Label>
                            <Input
                                id="name"
                                required
                                value={form.data.name}
                                onChange={(e) =>
                                    form.setData('name', e.target.value)
                                }
                                placeholder="Ex.: Albergue de Vilarinho"
                            />
                            <InputError message={form.errors.name} />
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
                                placeholder="Horários, preços, dicas…"
                                className="rounded-md border bg-transparent px-3 py-2 text-sm"
                            />
                            <InputError message={form.errors.description} />
                        </div>

                        <div className="grid gap-1">
                            <Label htmlFor="address">Morada</Label>
                            <Input
                                id="address"
                                value={form.data.address}
                                onChange={(e) =>
                                    form.setData('address', e.target.value)
                                }
                            />
                        </div>

                        <div className="grid grid-cols-2 gap-2">
                            <div className="grid gap-1">
                                <Label htmlFor="website">Site</Label>
                                <Input
                                    id="website"
                                    type="url"
                                    value={form.data.website}
                                    onChange={(e) =>
                                        form.setData('website', e.target.value)
                                    }
                                    placeholder="https://"
                                />
                                <InputError message={form.errors.website} />
                            </div>
                            <div className="grid gap-1">
                                <Label htmlFor="phone">Telefone</Label>
                                <Input
                                    id="phone"
                                    value={form.data.phone}
                                    onChange={(e) =>
                                        form.setData('phone', e.target.value)
                                    }
                                />
                            </div>
                        </div>

                        <Button
                            className="w-full"
                            disabled={form.processing || !marker}
                        >
                            {form.processing && <Spinner />}
                            {isAdmin ? 'Publicar' : 'Enviar proposta'}
                        </Button>
                    </form>

                    {myProposals.length > 0 && (
                        <section className="space-y-2">
                            <h2 className="text-sm font-bold">
                                As tuas propostas
                            </h2>
                            <ul className="space-y-1.5">
                                {myProposals.map((p) => (
                                    <li key={p.id}>
                                        <Link
                                            href={PoiController.show(p.id)}
                                            className="flex items-start justify-between gap-2 rounded-lg bg-muted p-2 text-sm hover:bg-muted/70"
                                        >
                                            <span>
                                                <span className="block font-medium">
                                                    {p.name}
                                                </span>
                                                <span className="text-xs text-muted-foreground">
                                                    {p.category} ·{' '}
                                                    {formatDate(p.created_at)}
                                                </span>
                                                {p.review_note && (
                                                    <span className="block text-xs text-muted-foreground italic">
                                                        “{p.review_note}”
                                                    </span>
                                                )}
                                            </span>
                                            <span
                                                className={cn(
                                                    'shrink-0 rounded px-1.5 py-0.5 text-[11px] font-semibold',
                                                    statusLabels[p.status]
                                                        .className,
                                                )}
                                            >
                                                {statusLabels[p.status].label}
                                            </span>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        </section>
                    )}
                </div>
            </div>
        </>
    );
}

PoiCreate.layout = {
    breadcrumbs: [
        { title: 'Pontos de interesse', href: PoiController.index() },
        { title: 'Propor', href: PoiController.create() },
    ],
};
