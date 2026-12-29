import { Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useSection } from '@/hooks/use-section';
import { sections } from '@/lib/navigation';
import type { SectionLink } from '@/lib/navigation';
import { cn } from '@/lib/utils';
import { create } from '@/routes';

/** Menu do telemóvel, em baixo: as entradas do menu com o Criar ao meio. */
export function MobileTabs() {
    const section = useSection();

    return (
        <nav
            aria-label="Menu"
            className="fixed inset-x-0 bottom-0 z-40 border-t bg-card pb-[env(safe-area-inset-bottom)] md:hidden"
        >
            <ul className="grid h-16 grid-cols-[1fr_1fr_1fr_1.5fr_1fr]">
                {sections.slice(0, 2).map((s) => (
                    <Tab key={s.key} link={s} active={section === s.key} />
                ))}
                <li>
                    <Link
                        href={create()}
                        aria-current={section === 'criar' ? 'page' : undefined}
                        className="flex h-full flex-col items-center justify-center gap-0.5 text-xs font-semibold"
                    >
                        <span className="flex h-8 w-11 items-center justify-center rounded-full bg-caminho text-[#17211b]">
                            <Plus className="size-5" />
                        </span>
                        Criar
                    </Link>
                </li>
                {sections.slice(2).map((s) => (
                    <Tab key={s.key} link={s} active={section === s.key} />
                ))}
            </ul>
        </nav>
    );
}

function Tab({ link, active }: { link: SectionLink; active: boolean }) {
    return (
        <li>
            <Link
                href={link.href}
                prefetch
                aria-current={active ? 'page' : undefined}
                className={cn(
                    'flex h-full flex-col items-center justify-center gap-1 text-xs whitespace-nowrap',
                    active
                        ? 'font-semibold text-forest dark:text-primary'
                        : 'text-muted-foreground',
                )}
            >
                <link.icon className="size-5" />
                {link.title}
            </Link>
        </li>
    );
}
