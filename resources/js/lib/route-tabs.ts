import { plan, show } from '@/routes/itineraries';

export type RouteTab = 'percurso' | 'dormir' | 'feed' | 'pessoas';

/**
 * Endereço de cada parte da rota. `start` abre o formulário "Comecei a rota".
 */
export function routeUrl(slug: string, tab: RouteTab, start = false): string {
    if (tab === 'dormir') {
        return plan.url(slug);
    }

    return show.url(slug, {
        query: {
            ver: tab === 'percurso' ? undefined : tab,
            comecar: start ? 1 : undefined,
        },
    });
}

/** O separador pedido no endereço da página da rota. */
export function readRouteTab(url: string): {
    tab: Exclude<RouteTab, 'dormir'>;
    starting: boolean;
} {
    const query = new URLSearchParams(url.split('?')[1] ?? '');
    const ver = query.get('ver');

    return {
        tab: ver === 'feed' || ver === 'pessoas' ? ver : 'percurso',
        starting: query.has('comecar'),
    };
}
