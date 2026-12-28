import { Head, Link, router } from '@inertiajs/react';
import { Route as RouteIcon } from 'lucide-react';
import { ExploreTabs } from '@/components/explore-tabs';
import { SealMark } from '@/components/seal-button';
import { SearchBox } from '@/components/search-box';
import { Badge } from '@/components/ui/badge';
import { formatDistance } from '@/lib/format';
import { explore } from '@/routes';
import { index, show } from '@/routes/itineraries';
import type { ItineraryListItem, Paginated } from '@/types';

export default function ItinerariesIndex({
    itineraries,
    q,
}: {
    itineraries: Paginated<ItineraryListItem>;
    q: string | null;
}) {
    return (
        <>
            <Head title="Rotas" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <header className="flex flex-col gap-3">
                    <h1 className="font-display text-3xl font-bold">
                        Explorar
                    </h1>
                    <SearchBox
                        key={q}
                        label="Procurar rotas"
                        placeholder="Nome da rota"
                        value={q}
                        onSearch={(text) =>
                            router.get(
                                index({ query: { q: text || undefined } }),
                            )
                        }
                        className="max-w-xl"
                    />
                    <ExploreTabs active="rotas" q={q} />
                </header>

                {itineraries.data.length === 0 ? (
                    <p className="rounded-xl border border-dashed bg-card p-10 text-center text-muted-foreground">
                        {q ? `Nenhuma rota com "${q}".` : 'Ainda não há rotas.'}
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
    breadcrumbs: [
        { title: 'Explorar', href: explore() },
        { title: 'Rotas', href: index() },
    ],
};
