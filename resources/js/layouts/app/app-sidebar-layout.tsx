import { usePage } from '@inertiajs/react';
import { AppContent } from '@/components/app-content';
import { AppShell } from '@/components/app-shell';
import { AppSidebar } from '@/components/app-sidebar';
import { AppSidebarHeader } from '@/components/app-sidebar-header';
import { GuestHeader } from '@/components/guest-header';
import { MobileTabs } from '@/components/mobile-tabs';
import type { AppLayoutProps } from '@/types';

export default function AppSidebarLayout({
    children,
    breadcrumbs = [],
}: AppLayoutProps) {
    const { auth } = usePage().props;

    // Sem conta não há menu: só o que se pode ver e como entrar.
    if (!auth.user) {
        return (
            <div className="flex min-h-svh w-full flex-col bg-background">
                <GuestHeader />
                <main className="flex min-w-0 flex-1 flex-col overflow-x-clip">
                    {children}
                </main>
            </div>
        );
    }

    return (
        <AppShell variant="sidebar">
            <AppSidebar />
            <AppContent
                variant="sidebar"
                className="min-w-0 overflow-x-clip pb-[calc(4rem+env(safe-area-inset-bottom))] md:pb-0"
            >
                <AppSidebarHeader breadcrumbs={breadcrumbs} />
                {children}
            </AppContent>
            <MobileTabs />
        </AppShell>
    );
}
