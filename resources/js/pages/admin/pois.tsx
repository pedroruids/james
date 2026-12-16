import { Head, Link } from '@inertiajs/react';
import { AlertTriangle, Globe, Phone } from 'lucide-react';
import PoiModerationController from '@/actions/App/Http/Controllers/Admin/PoiModerationController';
import PoiController from '@/actions/App/Http/Controllers/PoiController';
import { PoiMap } from '@/components/poi-map';
import { ReviewBox } from '@/components/poi-review-box';
import { formatDate } from '@/lib/itinerary';
import { groupOf } from '@/lib/pois';

import type { PoiDetail } from '@/types';

type Pending = PoiDetail & {
    duplicates: { id: number; name: string; distance_m: number }[];
};

type Props = {
    pending: Pending[];
    reviewedToday: number;
};

export default function AdminPois({ pending, reviewedToday }: Props) {
    return (
        <>
            <Head title="Moderação de POIs" />

            <div className="mx-auto max-w-5xl space-y-4 p-4">
                <div>
                    <h1 className="font-display text-2xl font-bold">
                        Moderação de POIs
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
            </div>
        </>
    );
}

AdminPois.layout = {
    breadcrumbs: [
        { title: 'Moderação de POIs', href: PoiModerationController.index() },
    ],
};
