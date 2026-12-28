import { Link, usePage } from '@inertiajs/react';
import { Bell, ShieldCheck } from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { Breadcrumbs } from '@/components/breadcrumbs';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { UserMenuContent } from '@/components/user-menu-content';
import { useInitials } from '@/hooks/use-initials';
import { dashboard } from '@/routes';
import { index as moderationIndex } from '@/routes/admin/pois';
import { index as notificationsIndex } from '@/routes/notifications';
import type { BreadcrumbItem as BreadcrumbItemType } from '@/types';

/** Computador: onde se está. Telemóvel: logótipo, avisos e conta (o resto está em baixo). */
export function AppSidebarHeader({
    breadcrumbs = [],
}: {
    breadcrumbs?: BreadcrumbItemType[];
}) {
    return (
        <>
            <header className="hidden h-16 shrink-0 items-center gap-2 border-b border-sidebar-border/50 px-4 transition-[width,height] ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:h-12 md:flex">
                <SidebarTrigger className="-ml-1" />
                <Breadcrumbs breadcrumbs={breadcrumbs} />
            </header>
            <MobileHeader />
        </>
    );
}

function MobileHeader() {
    const { auth, moderation, unreadNotifications } = usePage().props;
    const getInitials = useInitials();

    if (!auth.user) {
        return null;
    }

    return (
        <header className="flex h-16 shrink-0 items-center gap-1 border-b bg-card px-4 md:hidden">
            <Link
                href={dashboard()}
                className="mr-auto flex items-center gap-2"
            >
                <AppLogo />
            </Link>
            <Link
                href={notificationsIndex()}
                aria-label={
                    unreadNotifications > 0
                        ? `Avisos (${unreadNotifications} por ler)`
                        : 'Avisos'
                }
                className="relative flex size-11 items-center justify-center rounded-full"
            >
                <Bell className="size-5" />
                {unreadNotifications > 0 && (
                    <span className="absolute top-0.5 right-0.5 flex min-w-5 items-center justify-center rounded-full bg-variant px-1 text-[11px] leading-5 font-bold text-white">
                        {unreadNotifications > 99 ? '99+' : unreadNotifications}
                    </span>
                )}
            </Link>
            <DropdownMenu>
                <DropdownMenuTrigger
                    aria-label="A tua conta"
                    className="flex size-11 items-center justify-center rounded-full"
                >
                    <Avatar className="size-8">
                        <AvatarImage
                            src={auth.user.avatar}
                            alt={auth.user.name}
                        />
                        <AvatarFallback className="bg-secondary text-sm text-secondary-foreground">
                            {getInitials(auth.user.name)}
                        </AvatarFallback>
                    </Avatar>
                </DropdownMenuTrigger>
                <DropdownMenuContent className="w-60" align="end">
                    {moderation && (
                        <>
                            <DropdownMenuItem asChild>
                                <Link
                                    href={moderationIndex()}
                                    className="block w-full"
                                >
                                    <ShieldCheck className="mr-2" />
                                    Moderação
                                </Link>
                            </DropdownMenuItem>
                            <DropdownMenuSeparator />
                        </>
                    )}
                    <UserMenuContent user={auth.user} />
                </DropdownMenuContent>
            </DropdownMenu>
        </header>
    );
}
