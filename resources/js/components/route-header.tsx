import { Link, router } from '@inertiajs/react';
import {
    CalendarDays,
    Download,
    Ellipsis,
    Flag,
    FlagOff,
    MessageSquareText,
    Pencil,
} from 'lucide-react';
import type { MouseEvent, ReactNode } from 'react';
import ItineraryPlanController from '@/actions/App/Http/Controllers/ItineraryPlanController';
import { SendToDevice } from '@/components/send-to-device';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { formatDistance, formatElevation } from '@/lib/format';
import { stageDate } from '@/lib/itinerary';
import { routeUrl } from '@/lib/route-tabs';
import type { RouteTab } from '@/lib/route-tabs';
import { cn } from '@/lib/utils';
import { download, edit } from '@/routes/itineraries';
import { course } from '@/routes/itineraries/legs';
import type {
    Itinerary,
    ItineraryStop,
    ItinerarySummary,
    RouteHeaderInfo,
} from '@/types';

type Props = {
    itinerary: ItinerarySummary & Pick<Itinerary, 'totals' | 'legs'>;
    header: RouteHeaderInfo;
    tab: RouteTab;
    stops: ItineraryStop[] | null;
    selectedLegId?: number | null;
    /** Botões a mais, ex.: carimbar. */
    children?: ReactNode;
};

/**
 * Topo da página de uma rota, igual em todas as partes: um botão em destaque,
 * conforme a altura (enviar, começar ou publicar), o resto em "Mais opções", e
 * os separadores.
 */
export function RouteHeader({
    itinerary,
    header,
    tab,
    stops,
    selectedLegId,
    children,
}: Props) {
    const { slug, totals, legs } = itinerary;
    const facts = [
        itinerary.activity_label,
        totals.stages > 0 &&
            `${totals.stages} ${totals.stages === 1 ? 'dia' : 'dias'}`,
        totals.stages > 0 && formatDistance(totals.distance_m),
        totals.stages > 0 && `↑ ${formatElevation(totals.elevation_gain_m)}`,
        totals.optional > 0 &&
            `${totals.optional} ${totals.optional === 1 ? 'variante' : 'variantes'}`,
        itinerary.starts_on && `parte a ${stageDate(itinerary.starts_on, 1)}`,
        header.phase === 'ended' && 'terminaste esta rota',
        !header.can_edit && itinerary.user && `por ${itinerary.user.name}`,
    ].filter(Boolean);
    const next =
        header.phase === 'departure'
            ? {
                  icon: Flag,
                  label: 'Começar a rota',
                  href: routeUrl(slug, 'pessoas', 'start'),
                  className:
                      'bg-caminho text-[#17211b] hover:bg-caminho/85 h-11',
              }
            : header.phase === 'started' && tab !== 'feed'
              ? {
                    icon: MessageSquareText,
                    label: 'Publicar no feed',
                    href: routeUrl(slug, 'feed'),
                    className: 'h-11',
                }
              : null;

    return (
        <header className="flex flex-col gap-3">
            <div className="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
                <div className="min-w-0">
                    <h1 className="font-display text-3xl leading-tight font-bold text-balance md:text-4xl">
                        {itinerary.name}
                    </h1>
                    <p className="mt-1 text-muted-foreground">
                        {facts.join(' · ')}
                    </p>
                </div>
                <div className="flex flex-wrap items-center gap-2 lg:shrink-0">
                    {next && (
                        <Button asChild className={next.className}>
                            <Link
                                href={next.href}
                                onClick={(e) => openHere(e, tab, next.href)}
                            >
                                <next.icon /> {next.label}
                            </Link>
                        </Button>
                    )}
                    <SendToDevice
                        prominent={next === null && header.phase !== 'ended'}
                        courses={legs.map((leg) => ({
                            key: leg.id,
                            label: `${leg.label}: ${leg.name}`,
                            places: placesOn(
                                leg.id,
                                stops ?? [],
                                header.feed_places,
                            ),
                            url: (format) => course.url([slug, leg.id, format]),
                        }))}
                        initial={selectedLegId}
                        isPublic={itinerary.visibility === 'public'}
                        addPlaces={
                            header.can_edit && header.can_plan
                                ? {
                                      href: routeUrl(slug, 'dormir'),
                                      text: 'Juntar sítios onde comer, dormir ou parar',
                                  }
                                : undefined
                        }
                    />
                    {children}
                    <MoreOptions
                        slug={slug}
                        header={header}
                        tab={tab}
                        hasLegs={legs.length > 0}
                    />
                </div>
            </div>
            <RouteTabs slug={slug} header={header} active={tab} />
        </header>
    );
}

function MoreOptions({
    slug,
    header,
    tab,
    hasLegs,
}: {
    slug: string;
    header: RouteHeaderInfo;
    tab: RouteTab;
    hasLegs: boolean;
}) {
    if (!hasLegs && !header.can_edit) {
        return null;
    }

    const endUrl = routeUrl(slug, 'pessoas', 'end');

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button
                    variant="outline"
                    className="size-11"
                    aria-label="Mais opções"
                >
                    <Ellipsis />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="min-w-64">
                {hasLegs && (
                    <DropdownMenuItem asChild className="min-h-10">
                        <a href={download.url(slug)}>
                            <Download /> Descarregar GPX da rota
                        </a>
                    </DropdownMenuItem>
                )}
                {header.can_plan && (
                    <DropdownMenuItem asChild className="min-h-10">
                        <a href={ItineraryPlanController.calendar.url(slug)}>
                            <CalendarDays /> Pôr no calendário
                        </a>
                    </DropdownMenuItem>
                )}
                {header.can_edit && (
                    <DropdownMenuItem asChild className="min-h-10">
                        <Link href={edit(slug)}>
                            <Pencil /> Editar rota
                        </Link>
                    </DropdownMenuItem>
                )}
                {header.phase === 'started' && (
                    <DropdownMenuItem
                        className="min-h-10"
                        // Sem link: travar o clique deixava o menu aberto.
                        onSelect={() => goTo(endUrl, tab)}
                    >
                        <FlagOff /> Terminar a rota
                    </DropdownMenuItem>
                )}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

function RouteTabs({
    slug,
    header,
    active,
}: {
    slug: string;
    header: RouteHeaderInfo;
    active: RouteTab;
}) {
    const tabs: { key: RouteTab; label: string; shown: boolean }[] = [
        { key: 'percurso', label: 'Percurso', shown: true },
        { key: 'dormir', label: 'Dormir e comer', shown: header.can_plan },
        { key: 'feed', label: 'Feed', shown: true },
        { key: 'pessoas', label: 'Pessoas', shown: header.has_people },
    ];

    return (
        <nav
            aria-label="Partes da rota"
            className="-mx-4 flex gap-5 overflow-x-auto border-b px-4 sm:gap-7"
        >
            {tabs
                .filter((t) => t.shown)
                .map((t) => (
                    <Link
                        key={t.key}
                        href={routeUrl(slug, t.key)}
                        onClick={(e) =>
                            openHere(e, active, routeUrl(slug, t.key))
                        }
                        aria-current={t.key === active ? 'page' : undefined}
                        className={cn(
                            '-mb-px flex min-h-12 shrink-0 items-center border-b-[3px] font-semibold whitespace-nowrap',
                            t.key === active
                                ? 'border-forest text-forest dark:border-primary dark:text-primary'
                                : 'border-transparent text-muted-foreground hover:text-foreground',
                        )}
                    >
                        {t.label}
                    </Link>
                ))}
        </nav>
    );
}

/**
 * Percurso, Feed e Pessoas vêm no mesmo pedido: muda-se de um para o outro sem
 * voltar ao servidor, e o mapa fica como está. "Dormir e comer" é outro pedido.
 */
function openHere(event: MouseEvent, from: RouteTab, href: string) {
    const elsewhere =
        event.ctrlKey || event.metaKey || event.shiftKey || event.button !== 0;

    if (elsewhere || from === 'dormir' || href.includes('/plano')) {
        return;
    }

    event.preventDefault();
    goTo(href, from);
}

function goTo(href: string, from: RouteTab) {
    if (from === 'dormir') {
        router.visit(href);
    } else {
        router.push({ url: href, preserveScroll: true, preserveState: true });
    }
}

/** Sítios com local, do plano e do feed, que vão no ficheiro deste dia. */
function placesOn(
    legId: number,
    stops: ItineraryStop[],
    feed: RouteHeaderInfo['feed_places'],
): number {
    const planned = stops.filter((s) => s.leg_id === legId && s.lat !== null);
    const known = new Set(planned.map((s) => s.poi?.id).filter(Boolean));

    return (
        planned.length +
        feed.filter(
            (p) =>
                p.leg_id === legId &&
                !(p.poi_id !== null && known.has(p.poi_id)),
        ).length
    );
}
