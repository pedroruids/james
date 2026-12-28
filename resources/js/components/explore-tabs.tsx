import { Link } from '@inertiajs/react';
import { cn } from '@/lib/utils';
import { explore } from '@/routes';
import { index as itinerariesIndex } from '@/routes/itineraries';
import { index as placesIndex } from '@/routes/pois';
import { index as tracksIndex } from '@/routes/tracks';

export type ExploreKind = 'tudo' | 'rotas' | 'trilhos' | 'sitios';

/** O que se explora. A pesquisa segue de um lado para o outro. */
export function ExploreTabs({
    active,
    q = null,
}: {
    active: ExploreKind;
    q?: string | null;
}) {
    const options = { query: { q: q || undefined } };
    const tabs: { key: ExploreKind; label: string; href: string }[] = [
        { key: 'tudo', label: 'Tudo', href: explore.url(options) },
        { key: 'rotas', label: 'Rotas', href: itinerariesIndex.url(options) },
        { key: 'trilhos', label: 'Trilhos', href: tracksIndex.url(options) },
        // Os sítios procuram-se pelo mapa, não pelo nome.
        { key: 'sitios', label: 'Sítios', href: placesIndex.url() },
    ];

    return (
        <nav aria-label="O que explorar" className="flex flex-wrap gap-1.5">
            {tabs.map((tab) => (
                <Link
                    key={tab.key}
                    href={tab.href}
                    aria-current={tab.key === active ? 'page' : undefined}
                    className={cn(
                        'flex min-h-10 items-center rounded-full border px-4 text-sm font-semibold',
                        tab.key === active
                            ? 'border-forest bg-forest text-white'
                            : 'bg-card hover:border-forest',
                    )}
                >
                    {tab.label}
                </Link>
            ))}
        </nav>
    );
}
