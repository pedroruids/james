import { Link, usePage } from '@inertiajs/react';
import { Bell } from 'lucide-react';
import { Breadcrumbs } from '@/components/breadcrumbs';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { index as notificationsIndex } from '@/routes/notifications';
import type { BreadcrumbItem as BreadcrumbItemType } from '@/types';

export function AppSidebarHeader({
    breadcrumbs = [],
}: {
    breadcrumbs?: BreadcrumbItemType[];
}) {
    const { auth, unreadNotifications } = usePage().props;

    return (
        <header className="flex h-16 shrink-0 items-center gap-2 border-b border-sidebar-border/50 px-6 transition-[width,height] ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:h-12 md:px-4">
            <div className="flex items-center gap-2">
                <SidebarTrigger className="-ml-1" />
                <Breadcrumbs breadcrumbs={breadcrumbs} />
            </div>
            {auth.user && (
                <Link
                    href={notificationsIndex()}
                    aria-label={
                        unreadNotifications > 0
                            ? `Avisos (${unreadNotifications} por ler)`
                            : 'Avisos'
                    }
                    className="relative ml-auto flex size-9 items-center justify-center rounded-full text-muted-foreground hover:bg-muted hover:text-forest"
                >
                    <Bell className="size-5" />
                    {unreadNotifications > 0 && (
                        <span className="absolute -top-0.5 -right-0.5 flex min-w-5 items-center justify-center rounded-full bg-variant px-1 text-[11px] leading-5 font-bold text-white">
                            {unreadNotifications > 99
                                ? '99+'
                                : unreadNotifications}
                        </span>
                    )}
                </Link>
            )}
        </header>
    );
}
