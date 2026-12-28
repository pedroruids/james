import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import type { ReactNode } from 'react';

/** Linha de uma lista que abre uma página: ícone, nome e o que é. */
export function ListRow({
    href,
    icon,
    title,
    detail,
}: {
    href: string;
    icon: ReactNode;
    title: string;
    detail: string;
}) {
    return (
        <Link
            href={href}
            className="flex min-h-14 items-center gap-3 px-3 py-2.5 hover:bg-accent"
        >
            {icon}
            <span className="min-w-0 flex-1">
                <span className="line-clamp-2 leading-snug font-semibold">
                    {title}
                </span>
                <span className="block text-sm text-muted-foreground">
                    {detail}
                </span>
            </span>
            <ChevronRight className="size-4 shrink-0 text-muted-foreground" />
        </Link>
    );
}

/** Ícone redondo de uma linha, com a mesma medida para tudo. */
export function RowIcon({
    color,
    ink = '#ffffff',
    children,
}: {
    color: string;
    ink?: string;
    children: ReactNode;
}) {
    return (
        <span
            aria-hidden
            className="flex size-9 shrink-0 items-center justify-center rounded-full [&_svg]:size-[1.15rem]"
            style={{ background: color, color: ink }}
        >
            {children}
        </span>
    );
}
