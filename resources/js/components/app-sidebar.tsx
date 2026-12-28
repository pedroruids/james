import { Link, usePage } from '@inertiajs/react';
import { Bell, Plus, ShieldCheck } from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarGroup,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuBadge,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useSection } from '@/hooks/use-section';
import { sections } from '@/lib/navigation';
import { create, dashboard } from '@/routes';
import { index as moderationIndex } from '@/routes/admin/pois';
import { index as notificationsIndex } from '@/routes/notifications';

/** Menu do computador: quatro entradas e o botão Criar. No telemóvel é a `MobileTabs`. */
export function AppSidebar() {
    const { url, props } = usePage();
    const { moderation, unreadNotifications } = props;
    const section = useSection();
    const waiting = moderation
        ? moderation.pendingPois + moderation.pendingClaims
        : 0;

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader className="gap-3">
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={dashboard()} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                    <SidebarMenuItem className="mt-2">
                        <SidebarMenuButton
                            asChild
                            tooltip={{ children: 'Criar' }}
                            className="h-11 justify-center bg-caminho text-base font-semibold text-[#17211b] hover:bg-caminho/85 hover:text-[#17211b] active:bg-caminho/85 active:text-[#17211b]"
                        >
                            <Link
                                href={create()}
                                aria-current={
                                    section === 'criar' ? 'page' : undefined
                                }
                            >
                                <Plus />
                                <span className="group-data-[collapsible=icon]:hidden">
                                    Criar
                                </span>
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <SidebarGroup className="px-2 py-0">
                    <SidebarMenu>
                        {sections.map(({ key, title, href, icon: Icon }) => (
                            <SidebarMenuItem key={key}>
                                <SidebarMenuButton
                                    asChild
                                    isActive={section === key}
                                    tooltip={{ children: title }}
                                    className="h-11 text-[15px] data-[active=true]:bg-forest/10 data-[active=true]:font-semibold"
                                >
                                    <Link
                                        href={href}
                                        prefetch
                                        aria-current={
                                            section === key ? 'page' : undefined
                                        }
                                    >
                                        <Icon />
                                        <span>{title}</span>
                                    </Link>
                                </SidebarMenuButton>
                            </SidebarMenuItem>
                        ))}
                    </SidebarMenu>
                </SidebarGroup>
            </SidebarContent>

            <SidebarFooter>
                <SidebarMenu>
                    {moderation && (
                        <SidebarMenuItem>
                            <SidebarMenuButton
                                asChild
                                isActive={url.startsWith('/admin')}
                                tooltip={{ children: 'Moderação' }}
                            >
                                <Link href={moderationIndex()}>
                                    <ShieldCheck />
                                    <span>Moderação</span>
                                </Link>
                            </SidebarMenuButton>
                            {waiting > 0 && (
                                <SidebarMenuBadge>{waiting}</SidebarMenuBadge>
                            )}
                        </SidebarMenuItem>
                    )}
                    <SidebarMenuItem>
                        <SidebarMenuButton
                            asChild
                            isActive={url.startsWith('/avisos')}
                            tooltip={{
                                children:
                                    unreadNotifications > 0
                                        ? `Avisos (${unreadNotifications} por ler)`
                                        : 'Avisos',
                            }}
                        >
                            <Link href={notificationsIndex()}>
                                <Bell
                                    className={
                                        unreadNotifications > 0
                                            ? 'group-data-[collapsible=icon]:text-variant'
                                            : undefined
                                    }
                                />
                                <span>Avisos</span>
                            </Link>
                        </SidebarMenuButton>
                        {unreadNotifications > 0 && (
                            <SidebarMenuBadge className="rounded-full bg-variant font-bold text-white peer-hover/menu-button:text-white peer-data-[active=true]/menu-button:text-white">
                                {unreadNotifications > 99
                                    ? '99+'
                                    : unreadNotifications}
                            </SidebarMenuBadge>
                        )}
                    </SidebarMenuItem>
                </SidebarMenu>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
