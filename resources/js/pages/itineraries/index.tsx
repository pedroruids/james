import { Head, Link, usePage } from '@inertiajs/react';
import { Plus, Route as RouteIcon } from 'lucide-react';
import { SealMark } from '@/components/seal-button';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatDistance } from '@/lib/format';
import { create, index, show } from '@/routes/itineraries';
import type { ItineraryListItem, Paginated } from '@/types';

export default function ItinerariesIndex({
    itineraries,
}: {
    itineraries: Paginated<ItineraryListItem>;
}) {
    const { auth } = usePage().props;

    return (
        <>
            <Head title="Rotas" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <header className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h1 className="font-display text-3xl font-bold">
                            Rotas
                        </h1>
                        <p className="text-muted-foreground">
                            Rotas de um ou vários dias, com etapas, variantes
                            opcionais e um feed de notas, POIs e fotos.
                        </p>
                    </div>
                    {auth.user && (
                        <Button asChild>
                            <Link href={create()}>
                                <Plus /> Planear rota
                            </Link>
                        </Button>
                    )}
                </header>

                {itineraries.data.length === 0 ? (
                    <p className="rounded-xl border border-dashed bg-card p-10 text-center text-muted-foreground">
                        Ainda não há rotas.{' '}
                        {auth.user
                            ? 'Começa por planear a primeira.'
                            : 'Entra para planear a primeira.'}
                    </p>
                ) : (
                    <ul className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                        {itineraries.data.map((itinerary) => (
                            <li key={itinerary.id}>
                                <Link
                                    href={show(itinerary.slug)}
                                    className="flex h-full flex-col gap-3 rounded-2xl border bg-card p-5 transition hover:border-primary"
                                >
                                    <div className="flex items-start justify-between gap-2">
                                        <span className="flex size-10 items-center justify-center rounded-full bg-caminho/20 text-forest">
                                            <RouteIcon className="size-5" />
                                        </span>
                                        <div className="flex gap-1">
                                            {itinerary.visibility !==
                                                'public' && (
                                                <Badge variant="outline">
                                                    {itinerary.visibility ===
                                                    'private'
                                                        ? 'Privada'
                                                        : 'Por link'}
                                                </Badge>
                                            )}
                                            <Badge variant="secondary">
                                                {itinerary.activity_label}
                                            </Badge>
                                        </div>
                                    </div>
                                    <div>
                                        <h2 className="font-display text-xl leading-tight font-bold">
                                            {itinerary.name}
                                        </h2>
                                        {itinerary.user && (
                                            <p className="text-sm text-muted-foreground">
                                                por {itinerary.user.name}
                                            </p>
                                        )}
                                    </div>
                                    <dl className="mt-auto flex gap-5 text-sm">
                                        <div>
                                            <dt className="text-muted-foreground">
                                                Distância
                                            </dt>
                                            <dd className="font-display text-lg font-bold">
                                                {formatDistance(
                                                    itinerary.distance_m,
                                                )}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-muted-foreground">
                                                Dias
                                            </dt>
                                            <dd className="font-display text-lg font-bold">
                                                {itinerary.stages_count}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-muted-foreground">
                                                Variantes
                                            </dt>
                                            <dd className="font-display text-lg font-bold">
                                                {itinerary.optional_count}
                                            </dd>
                                        </div>
                                        {!!itinerary.seals_count && (
                                            <div>
                                                <dt className="text-muted-foreground">
                                                    Carimbos
                                                </dt>
                                                <dd className="flex items-center gap-1 font-display text-lg font-bold text-variant">
                                                    <SealMark className="size-4" />
                                                    {itinerary.seals_count}
                                                </dd>
                                            </div>
                                        )}
                                    </dl>
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}

                {(itineraries.links.prev || itineraries.links.next) && (
                    <nav className="flex justify-between">
                        {itineraries.links.prev ? (
                            <Link href={itineraries.links.prev}>
                                ← Anteriores
                            </Link>
                        ) : (
                            <span />
                        )}
                        {itineraries.links.next && (
                            <Link href={itineraries.links.next}>
                                Seguintes →
                            </Link>
                        )}
                    </nav>
                )}
            </div>
        </>
    );
}

ItinerariesIndex.layout = {
    breadcrumbs: [{ title: 'Rotas', href: index() }],
};
