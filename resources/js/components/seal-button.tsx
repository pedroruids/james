import { router } from '@inertiajs/react';
import { useState } from 'react';
import { cn } from '@/lib/utils';
import type { SealSummary } from '@/types';

/**
 * O carimbo da credencial, desenhado à maneira do james: dois anéis e uma
 * montanha. Usado no botão de carimbar e onde se mostram carimbos.
 */
export function SealMark({
    className,
    filled = false,
}: {
    className?: string;
    filled?: boolean;
}) {
    return (
        <svg
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            strokeWidth={1.6}
            strokeLinecap="round"
            strokeLinejoin="round"
            aria-hidden="true"
            className={className}
        >
            <circle
                cx="12"
                cy="12"
                r="10"
                fill={filled ? 'currentColor' : 'none'}
                fillOpacity={filled ? 0.14 : 0}
            />
            <circle cx="12" cy="12" r="7.4" strokeDasharray="1.6 1.9" />
            <path
                d="M7.2 15.2 10.4 9.8l2.1 3.1 1.5-1.9 2.8 4.2Z"
                fill={filled ? 'currentColor' : 'none'}
            />
        </svg>
    );
}

/** Inclinação de cada carimbo (-12° a 12°), estável para a mesma coisa. */
function angleFor(seed: number): number {
    return ((seed * 37) % 25) - 12;
}

function names(recent: string[], count: number): string | null {
    if (recent.length === 0) {
        return null;
    }

    const rest = count - recent.length;

    if (rest > 0) {
        return `${recent.join(', ')} e mais ${rest}`;
    }

    if (recent.length === 1) {
        return recent[0];
    }

    return `${recent.slice(0, -1).join(', ')} e ${recent[recent.length - 1]}`;
}

type Props = {
    seals: SealSummary;
    canSeal: boolean;
    /** URL do POST que carimba ou tira o carimbo. */
    url: string;
    /** Dá a inclinação do carimbo (normalmente o id). */
    seed: number;
    /** `lg`: botão com texto e quem carimbou (páginas da rota e do trilho). */
    size?: 'sm' | 'lg';
    /** O que dizer quando não se pode carimbar. */
    reason?: string;
    className?: string;
};

/**
 * Carimbar: o "gosto" do james, para entradas do feed, comentários, rotas e
 * trilhos. Carimbar outra vez tira o carimbo.
 */
export function SealButton({
    seals,
    canSeal,
    url,
    seed,
    size = 'sm',
    reason = 'Os carimbos são dados pelos outros: não se carimba o que é teu.',
    className,
}: Props) {
    const [pressing, setPressing] = useState(false);
    const [busy, setBusy] = useState(false);
    const angle = angleFor(seed);

    const toggle = () => {
        if (!canSeal || busy) {
            return;
        }

        setPressing(!seals.mine);
        router.post(
            url,
            {},
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
            },
        );
    };

    const mark = (
        <span
            className={cn(
                'inline-flex',
                pressing && seals.mine && 'animate-seal',
            )}
            style={{
                ['--seal-angle' as string]: `${seals.mine ? angle : 0}deg`,
                transform: `rotate(${seals.mine ? angle : 0}deg)`,
            }}
            onAnimationEnd={() => setPressing(false)}
        >
            <SealMark
                filled={seals.mine}
                className={size === 'lg' ? 'size-6' : 'size-[1.15rem]'}
            />
        </span>
    );

    const countLabel =
        seals.count === 1 ? '1 carimbo' : `${seals.count} carimbos`;
    const title = canSeal
        ? seals.mine
            ? 'Tirar o meu carimbo'
            : 'Carimbar'
        : reason;

    if (size === 'lg') {
        const who = names(seals.recent, seals.count);

        return (
            <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                <button
                    type="button"
                    onClick={toggle}
                    disabled={!canSeal || busy}
                    aria-pressed={seals.mine}
                    title={title}
                    className={cn(
                        'inline-flex min-h-10 items-center gap-2 rounded-full border-2 px-3.5 font-display text-sm font-bold tracking-wide uppercase transition',
                        seals.mine
                            ? 'border-variant bg-variant/10 text-variant'
                            : 'border-dashed border-variant/60 text-variant hover:border-solid hover:bg-variant/5',
                        !canSeal &&
                            'cursor-default opacity-70 hover:border-dashed hover:bg-transparent',
                    )}
                >
                    {mark}
                    {seals.mine
                        ? 'Carimbado'
                        : canSeal
                          ? 'Carimbar'
                          : 'Carimbos'}
                    {seals.count > 0 && (
                        <span className="tabular-nums">· {seals.count}</span>
                    )}
                </button>
                <span className="text-sm text-muted-foreground">
                    {who
                        ? `Carimbado por ${who}`
                        : canSeal
                          ? 'Sê o primeiro a carimbar.'
                          : reason}
                </span>
            </div>
        );
    }

    return (
        <button
            type="button"
            onClick={toggle}
            disabled={!canSeal || busy}
            aria-pressed={seals.mine}
            aria-label={`${title ?? 'Carimbos'} (${countLabel})`}
            title={title ?? countLabel}
            className={cn(
                'flex min-h-8 items-center gap-1.5 font-semibold transition',
                seals.mine ? 'text-variant' : 'hover:text-variant',
                !canSeal && 'cursor-default hover:text-inherit',
                className,
            )}
        >
            {mark}
            {seals.count > 0 || !canSeal ? (
                <span className="tabular-nums">{seals.count}</span>
            ) : (
                <span>Carimbar</span>
            )}
        </button>
    );
}
