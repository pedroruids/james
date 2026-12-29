import { Link } from '@inertiajs/react';
import { Bike, Footprints } from 'lucide-react';
import { cn } from '@/lib/utils';
import type { TravelMode } from '@/types';

const modes = [
    { mode: 'foot', param: 'pe', label: 'A pé', icon: Footprints },
    { mode: 'bike', param: 'bicicleta', label: 'De bicicleta', icon: Bike },
] as const;

/**
 * A pé ou de bicicleta: muda as etapas, os avisos e os serviços da página.
 */
export function ModeSwitch({
    mode,
    only,
    href,
}: {
    mode: TravelMode;
    /** Só estes modos (há Grandes Rotas só a pé). Por omissão, todos. */
    only?: TravelMode[];
    /** Endereço da mesma página noutro modo. */
    href: (param: string) => string;
}) {
    return (
        <nav
            aria-label="Como vais"
            className="inline-flex gap-1 rounded-full border bg-card p-1"
        >
            {modes
                .filter((m) => !only || only.includes(m.mode))
                .map(({ mode: key, param, label, icon: Icon }) => (
                    <Link
                        key={key}
                        href={href(param)}
                        preserveScroll
                        replace
                        aria-current={key === mode ? 'true' : undefined}
                        className={cn(
                            'flex min-h-10 items-center gap-2 rounded-full px-4 text-sm font-semibold',
                            key === mode
                                ? 'bg-forest text-white'
                                : 'text-muted-foreground hover:text-foreground',
                        )}
                    >
                        <Icon className="size-4" /> {label}
                    </Link>
                ))}
        </nav>
    );
}
