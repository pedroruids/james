import { Head, Link, useForm } from '@inertiajs/react';
import { AlertTriangle, Globe, Phone } from 'lucide-react';
import PoiModerationController from '@/actions/App/Http/Controllers/Admin/PoiModerationController';
import PoiController from '@/actions/App/Http/Controllers/PoiController';
import { PoiMap } from '@/components/poi-map';
import { ReviewBox } from '@/components/poi-review-box';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDate } from '@/lib/itinerary';
import { groupOf } from '@/lib/pois';

import type { PoiDetail } from '@/types';

type Pending = PoiDetail & {
    duplicates: { id: number; name: string; distance_m: number }[];
};

type Claim = {
    id: number;
    message: string;
    created_at: string | null;
    user: { name: string; email: string };
    poi: {
        id: number;
        name: string;
        category: string;
        address: string | null;
        website: string | null;
        phone: string | null;
    };
};

type Props = {
    pending: Pending[];
    reviewedToday: number;
    claims: Claim[];
};

export default function AdminPois({ pending, reviewedToday, claims }: Props) {
    return (
        <>
            <Head title="Moderação de sítios" />

            <div className="mx-auto max-w-5xl space-y-4 p-4">
                <div>
                    <h1 className="font-display text-2xl font-bold">
                        Moderação de sítios
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        {pending.length === 0
                            ? 'Não há propostas à espera.'
                            : `${pending.length} ${pending.length === 1 ? 'proposta' : 'propostas'} à espera, as mais antigas primeiro.`}{' '}
                        {reviewedToday > 0 && `${reviewedToday} revistas hoje.`}
                    </p>
                </div>

                {pending.map((poi) => {
                    const group = groupOf(poi.category.group);

                    return (
                        <article
                            key={poi.id}
                            className="grid gap-4 rounded-xl border bg-card p-4 md:grid-cols-[240px_minmax(0,1fr)_260px]"
                        >
                            <PoiMap
                                className="h-44 overflow-hidden rounded-lg border"
                                interactive={false}
                                center={{
                                    lat: poi.lat,
                                    lon: poi.lon,
                                    zoom: 15,
                                }}
                                pois={[
                                    {
                                        type: 'Feature',
                                        id: poi.id,
                                        geometry: {
                                            type: 'Point',
                                            coordinates: [poi.lon, poi.lat],
                                        },
                                        properties: {
                                            id: poi.id,
                                            name: poi.name,
                                            description: null,
                                            category: poi.category.slug,
                                            category_name: poi.category.name,
                                            group: poi.category.group,
                                            icon: null,
                                            status: 'approved',
                                            stamps: false,
                                        },
                                    },
                                ]}
                            />

                            <div className="min-w-0 space-y-1 text-sm">
                                <span
                                    className="text-xs font-bold uppercase"
                                    style={{ color: group.color }}
                                >
                                    {poi.category.name}
                                </span>
                                <Link
                                    href={PoiController.show(poi.id)}
                                    className="block font-display text-lg font-bold hover:underline"
                                >
                                    {poi.name}
                                </Link>
                                <p className="text-xs text-muted-foreground">
                                    {poi.user?.name ?? 'Anónimo'} ·{' '}
                                    {formatDate(poi.created_at)} ·{' '}
                                    {poi.lat.toFixed(5)}, {poi.lon.toFixed(5)}
                                </p>
                                {poi.description && (
                                    <p className="line-clamp-3">
                                        {poi.description}
                                    </p>
                                )}
                                {poi.address && (
                                    <p className="text-muted-foreground">
                                        {poi.address}
                                    </p>
                                )}
                                <p className="flex flex-wrap gap-3 text-muted-foreground">
                                    {poi.phone && (
                                        <span>
                                            <Phone className="mr-1 inline size-3.5" />
                                            {poi.phone}
                                        </span>
                                    )}
                                    {poi.website && (
                                        <a
                                            href={poi.website}
                                            target="_blank"
                                            rel="noreferrer nofollow"
                                            className="text-forest hover:underline"
                                        >
                                            <Globe className="mr-1 inline size-3.5" />
                                            {poi.website.replace(
                                                /^https?:\/\//,
                                                '',
                                            )}
                                        </a>
                                    )}
                                </p>
                                {poi.duplicates.length > 0 && (
                                    <div className="rounded-lg bg-caminho/15 p-2 text-xs text-amber-900">
                                        <AlertTriangle className="mr-1 inline size-3.5" />
                                        Possível duplicado:{' '}
                                        {poi.duplicates.map((d, i) => (
                                            <span key={d.id}>
                                                {i > 0 && ', '}
                                                <Link
                                                    href={PoiController.show(
                                                        d.id,
                                                    )}
                                                    className="font-semibold underline"
                                                >
                                                    {d.name}
                                                </Link>{' '}
                                                a {d.distance_m} m
                                            </span>
                                        ))}
                                    </div>
                                )}
                            </div>

                            <ReviewBox poi={poi} compact />
                        </article>
                    );
                })}

                <section className="space-y-3 pt-4">
                    <div>
                        <h2 className="font-display text-xl font-bold">
                            Pedidos para gerir fichas
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            {claims.length === 0
                                ? 'Não há pedidos à espera.'
                                : 'Confirma, por exemplo pelo telefone ou site da ficha, que a pessoa é mesmo do sítio.'}
                        </p>
                    </div>

                    {claims.map((claim) => (
                        <ClaimCard key={claim.id} claim={claim} />
                    ))}
                </section>
            </div>
        </>
    );
}

AdminPois.layout = {
    breadcrumbs: [
        { title: 'Moderação de sítios', href: PoiModerationController.index() },
    ],
};

function ClaimCard({ claim }: { claim: Claim }) {
    const form = useForm({ status: '', note: '' });
    const send = (status: 'approved' | 'rejected') => {
        form.transform((data) => ({ ...data, status }));
        form.patch(PoiModerationController.reviewClaim.url(claim.id), {
            preserveScroll: true,
        });
    };

    return (
        <article className="grid gap-4 rounded-xl border p-4 md:grid-cols-[minmax(0,1fr)_260px]">
            <div className="space-y-2 text-sm">
                <p className="text-xs font-bold tracking-wide text-muted-foreground uppercase">
                    {claim.poi.category}
                </p>
                <Link
                    href={PoiController.show(claim.poi.id)}
                    className="font-display text-lg font-bold hover:underline"
                >
                    {claim.poi.name}
                </Link>
                <p>
                    <strong>{claim.user.name}</strong> ({claim.user.email})
                    {claim.created_at && ` · ${formatDate(claim.created_at)}`}
                </p>
                <blockquote className="border-l-4 pl-3 whitespace-pre-line text-muted-foreground">
                    {claim.message}
                </blockquote>
                <div className="flex flex-wrap gap-3 text-xs text-muted-foreground">
                    {claim.poi.phone && (
                        <span className="inline-flex items-center gap-1">
                            <Phone className="size-3.5" /> {claim.poi.phone}
                        </span>
                    )}
                    {claim.poi.website && (
                        <a
                            href={claim.poi.website}
                            target="_blank"
                            rel="noreferrer nofollow"
                            className="inline-flex items-center gap-1 underline"
                        >
                            <Globe className="size-3.5" /> site da ficha
                        </a>
                    )}
                </div>
            </div>
            <div className="space-y-2">
                <Input
                    aria-label="Nota (opcional)"
                    placeholder="Nota (opcional)"
                    value={form.data.note}
                    onChange={(e) => form.setData('note', e.target.value)}
                />
                <div className="grid grid-cols-2 gap-2">
                    <Button
                        disabled={form.processing}
                        onClick={() => send('approved')}
                    >
                        Aprovar
                    </Button>
                    <Button
                        variant="outline"
                        disabled={form.processing}
                        onClick={() => send('rejected')}
                    >
                        Recusar
                    </Button>
                </div>
            </div>
        </article>
    );
}
