import { plan, show } from '@/routes/itineraries';

export type RouteTab = 'percurso' | 'dormir' | 'feed' | 'pessoas';

/** O formulário a abrir em Pessoas: "Comecei a rota" ou "Terminar a rota". */
export type RouteAction = 'start' | 'end';

/** Endereço de cada parte da rota, com o formulário a abrir, se houver. */
export function routeUrl(
    slug: string,
    tab: RouteTab,
    action?: RouteAction,
): string {
    if (tab === 'dormir') {
        return plan.url(slug);
    }

    return show.url(slug, {
        query: {
            ver: tab === 'percurso' ? undefined : tab,
            comecar: action === 'start' ? 1 : undefined,
            terminar: action === 'end' ? 1 : undefined,
        },
    });
}

/** O separador pedido no endereço da página da rota. */
export function readRouteTab(url: string): {
    tab: Exclude<RouteTab, 'dormir'>;
    action: RouteAction | null;
} {
    const query = new URLSearchParams(url.split('?')[1] ?? '');
    const ver = query.get('ver');

    return {
        tab: ver === 'feed' || ver === 'pessoas' ? ver : 'percurso',
        action: query.has('terminar')
            ? 'end'
            : query.has('comecar')
              ? 'start'
              : null,
    };
}
