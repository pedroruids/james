import { Head, Link, router } from '@inertiajs/react';
import {
    BadgeCheck,
    Clock,
    Globe,
    MapPin,
    Navigation,
    Pencil,
    Phone,
    Stamp,
    Trash2,
} from 'lucide-react';
import PoiController from '@/actions/App/Http/Controllers/PoiController';
import RatingController from '@/actions/App/Http/Controllers/RatingController';
import { ResizableMapFrame } from '@/components/resizable-map-frame';
import { PoiClaimBox } from '@/components/poi-claim-box';
import { PoiMap } from '@/components/poi-map';
import { ReviewBox } from '@/components/poi-review-box';
import { RatingsSection } from '@/components/ratings-section';
import { Button } from '@/components/ui/button';
import { formatDate } from '@/lib/itinerary';
import { groupOf, statusLabels } from '@/lib/pois';
import { cn } from '@/lib/utils';
import { explore } from '@/routes';
import type {
    PoiClaimStatus,
    PoiDetail,
    PoiFeature,
    RatingSummary,
} from '@/types';

type Props = {
    poi: PoiDetail;
    ratings: RatingSummary;
    can: {
        review: boolean;
        delete: boolean;
        rate: boolean;
        update: boolean;
        claim: boolean;
    };
    myClaim: PoiClaimStatus | null;
};

export default function PoiShow({ poi, ratings, can, myClaim }: Props) {
    const group = groupOf(poi.category.group);
    const feature: PoiFeature = {
        type: 'Feature',
        id: poi.id,
        geometry: { type: 'Point', coordinates: [poi.lon, poi.lat] },
        properties: {
            id: poi.id,
            name: poi.name,
            description: poi.description,
            category: poi.category.slug,
            category_name: poi.category.name,
            group: poi.category.group,
            icon: null,
            status: poi.status,
            stamps: poi.stamps,
        },
    };
    const directions = `https://www.google.com/maps/dir/?api=1&destination=${poi.lat},${poi.lon}`;

    return (
        <>
            <Head title={poi.name} />

            <div className="mx-auto grid max-w-6xl gap-6 p-4 lg:grid-cols-[minmax(0,1fr)_380px]">
                <div className="space-y-4">
                    {poi.status !== 'approved' && (
                        <div
                            className={cn(
                                'rounded-xl px-4 py-3 text-sm',
                                statusLabels[poi.status].className,
                            )}
                        >
                            <strong>{statusLabels[poi.status].label}.</strong>{' '}
                            {poi.status === 'pending'
                                ? 'Só tu (e quem modera) vês este sítio até ser aprovado.'
                                : (poi.review_note ?? 'Não foi publicado.')}
                        </div>
                    )}

                    <header className="space-y-1">
                        <span
                            className="text-xs font-bold tracking-wide uppercase"
                            style={{ color: group.color }}
                        >
                            {group.label} · {poi.category.name}
                        </span>
                        <h1 className="font-display text-3xl font-bold">
                            {poi.name}
                        </h1>
                        {poi.managed && (
                            <p className="inline-flex items-center gap-1 rounded-full bg-[#1E4634]/10 px-2.5 py-0.5 text-xs font-semibold text-[#1E4634]">
                                <BadgeCheck className="size-3.5" />
                                Ficha gerida pelo dono
                            </p>
                        )}
                        {poi.stamps && (
                            <p className="ml-1 inline-flex items-center gap-1 rounded-full bg-[#F2B705]/20 px-2.5 py-0.5 text-xs font-semibold text-[#6b5200]">
                                <Stamp className="size-3.5" />
                                Carimba a credencial
                            </p>
                        )}
                        <p className="text-sm text-muted-foreground">
                            {poi.source === 'admin'
                                ? 'Carregado pela equipa do james'
                                : poi.source === 'osm'
                                  ? 'Dados do OpenStreetMap (© contribuidores do OSM, ODbL)'
                                  : `Proposto por ${poi.user?.name ?? 'alguém da comunidade'}`}
                            {poi.created_at &&
                                ` · ${formatDate(poi.created_at)}`}
                        </p>
                    </header>

                    <ResizableMapFrame storageKey="poi" defaultHeight="20rem">
                        <PoiMap
                            className="h-full overflow-hidden rounded-xl border"
                            pois={[feature]}
                            center={{ lat: poi.lat, lon: poi.lon, zoom: 15 }}
                        />
                    </ResizableMapFrame>

                    {poi.description && (
                        <p className="whitespace-pre-line">{poi.description}</p>
                    )}

                    <RatingsSection
                        ratings={ratings}
                        canRate={can.rate}
                        storeUrl={RatingController.ratePoi.url(poi.id)}
                        destroyUrl={RatingController.unratePoi.url(poi.id)}
                        cannotRateReason={
                            poi.status !== 'approved'
                                ? 'Só se avalia depois de aprovado.'
                                : poi.managed && can.update
                                  ? 'É o teu sítio: as avaliações são de quem passa por cá.'
                                  : 'Não podes avaliar um sítio proposto por ti.'
                        }
                    />
                </div>

                <aside className="space-y-4">
                    <div className="space-y-2 rounded-xl border bg-card p-4 text-sm">
                        <Button asChild className="w-full">
                            <a
                                href={directions}
                                target="_blank"
                                rel="noreferrer"
                            >
                                <Navigation /> Como chegar
                            </a>
                        </Button>
                        <Button asChild variant="outline" className="w-full">
                            <Link
                                href={PoiController.index({
                                    query: { lat: poi.lat, lon: poi.lon },
                                })}
                            >
                                <MapPin /> Ver o que há à volta
                            </Link>
                        </Button>
                        <dl className="space-y-2 pt-2">
                            {poi.address && (
                                <div className="flex gap-2">
                                    <MapPin className="size-4 shrink-0 text-muted-foreground" />
                                    <dd>{poi.address}</dd>
                                </div>
                            )}
                            {poi.opening_hours && (
                                <div className="flex gap-2">
                                    <Clock className="size-4 shrink-0 text-muted-foreground" />
                                    <dd className="whitespace-pre-line">
                                        {poi.opening_hours}
                                    </dd>
                                </div>
                            )}
                            {poi.phone && (
                                <div className="flex gap-2">
                                    <Phone className="size-4 shrink-0 text-muted-foreground" />
                                    <dd>
                                        <a href={`tel:${poi.phone}`}>
                                            {poi.phone}
                                        </a>
                                    </dd>
                                </div>
                            )}
                            {poi.website && (
                                <div className="flex gap-2">
                                    <Globe className="size-4 shrink-0 text-muted-foreground" />
                                    <dd className="truncate">
                                        <a
                                            href={poi.website}
                                            target="_blank"
                                            rel="noreferrer nofollow"
                                            className="text-forest hover:underline"
                                        >
                                            {poi.website.replace(
                                                /^https?:\/\//,
                                                '',
                                            )}
                                        </a>
                                    </dd>
                                </div>
                            )}
                            <div className="text-xs text-muted-foreground">
                                {poi.lat.toFixed(5)}, {poi.lon.toFixed(5)}
                            </div>
                        </dl>
                    </div>

                    {can.update && (
                        <Button asChild variant="outline" className="w-full">
                            <Link href={PoiController.edit.url(poi.id)}>
                                <Pencil /> Editar ficha
                            </Link>
                        </Button>
                    )}

                    {poi.status === 'approved' && !poi.managed && (
                        <PoiClaimBox
                            poiId={poi.id}
                            canClaim={can.claim}
                            claim={myClaim}
                        />
                    )}

                    {can.review && poi.status === 'pending' && (
                        <ReviewBox poi={poi} />
                    )}

                    {can.delete && (
                        <Button
                            variant="ghost"
                            className="w-full text-red-700"
                            onClick={() => {
                                if (confirm(`Apagar "${poi.name}"?`)) {
                                    router.delete(
                                        PoiController.destroy.url(poi.id),
                                    );
                                }
                            }}
                        >
                            <Trash2 />
                            {poi.status === 'approved'
                                ? 'Apagar sítio'
                                : 'Retirar proposta'}
                        </Button>
                    )}
                </aside>
            </div>
        </>
    );
}

PoiShow.layout = (props: Props) => ({
    breadcrumbs: [
        { title: 'Explorar', href: explore() },
        { title: 'Sítios', href: PoiController.index() },
        { title: props.poi.name, href: '#' },
    ],
});
