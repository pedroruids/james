import { Link } from '@inertiajs/react';
import AppLogo from '@/components/app-logo';
import { Button } from '@/components/ui/button';
import { useSection } from '@/hooks/use-section';
import { CAMINHOS_TITLE } from '@/lib/caminhos';
import { cn } from '@/lib/utils';
import { explore, home, login, register } from '@/routes';
import { index as caminhosIndex } from '@/routes/caminhos';

/** Topo das páginas para quem ainda não entrou. */
export function GuestHeader() {
    const section = useSection();
    const links = [
        { key: 'explorar', title: 'Explorar', href: explore.url() },
        {
            key: 'caminhos',
            title: CAMINHOS_TITLE,
            href: caminhosIndex.url(),
        },
    ];

    return (
        <header className="flex shrink-0 flex-wrap items-center gap-x-6 border-b bg-card px-4 md:h-16 md:flex-nowrap md:px-8">
            <Link href={home()} className="flex h-16 items-center gap-2">
                <AppLogo />
            </Link>
            <nav
                aria-label="Menu"
                className="order-last flex w-full gap-6 md:order-none md:w-auto"
            >
                {links.map((link) => (
                    <Link
                        key={link.key}
                        href={link.href}
                        prefetch
                        aria-current={section === link.key ? 'page' : undefined}
                        className={cn(
                            'flex h-11 items-center border-b-[3px] font-medium md:h-16',
                            section === link.key
                                ? 'border-forest text-forest'
                                : 'border-transparent hover:text-forest',
                        )}
                    >
                        {link.title}
                    </Link>
                ))}
            </nav>
            <div className="ml-auto flex gap-2">
                <Button variant="outline" asChild>
                    <Link href={login()}>Entrar</Link>
                </Button>
                <Button asChild>
                    <Link href={register()}>Criar conta</Link>
                </Button>
            </div>
        </header>
    );
}
