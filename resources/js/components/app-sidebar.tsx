import { Link, usePage } from '@inertiajs/react';
import {
    Footprints,
    FolderHeart,
    LayoutGrid,
    Map,
    MapPin,
    PenLine,
    Route,
    Rss,
    ShieldCheck,
    Upload,
} from 'lucide-react';
import PoiModerationController from '@/actions/App/Http/Controllers/Admin/PoiModerationController';
import PoiController from '@/actions/App/Http/Controllers/PoiController';
import TrackEditorController from '@/actions/App/Http/Controllers/TrackEditorController';
import AppLogo from '@/components/app-logo';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard, feed, library } from '@/routes';
import { index as caminhosIndex } from '@/routes/caminhos';
import { index as itinerariesIndex } from '@/routes/itineraries';
import { create as createTrack, index as tracksIndex } from '@/routes/tracks';
import type { NavItem } from '@/types';

const mainNavItems: NavItem[] = [
    {
        title: 'Dashboard',
        href: dashboard(),
        icon: LayoutGrid,
    },
    {
        title: 'Feed',
        href: feed(),
        icon: Rss,
    },
    {
        title: 'Os meus trilhos e rotas',
        href: library(),
        icon: FolderHeart,
    },
    {
        title: 'Caminhos de Santiago',
        href: caminhosIndex(),
        icon: Footprints,
    },
    {
        title: 'Explorar trilhos',
        href: tracksIndex(),
        icon: Map,
    },
    {
        title: 'Rotas',
        href: itinerariesIndex(),
        icon: Route,
    },
    {
        title: 'Pontos de interesse',
        href: PoiController.index(),
        icon: MapPin,
    },
    {
        title: 'Carregar trilho',
        href: createTrack(),
        icon: Upload,
    },
    {
        title: 'Desenhar trilho',
        href: TrackEditorController.create(),
        icon: PenLine,
    },
];

export function AppSidebar() {
    const { moderation } = usePage().props;
    const items: NavItem[] = moderation
        ? [
              ...mainNavItems,
              {
                  title:
                      moderation.pendingPois + moderation.pendingClaims
                          ? `Moderação (${moderation.pendingPois + moderation.pendingClaims})`
                          : 'Moderação',
                  href: PoiModerationController.index(),
                  icon: ShieldCheck,
              },
          ]
        : mainNavItems;

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={dashboard()} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={items} />
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
