import { GripHorizontal } from 'lucide-react';
import { useRef, useState } from 'react';
import type {
    CSSProperties,
    KeyboardEvent,
    PointerEvent,
    ReactNode,
} from 'react';
import { cn } from '@/lib/utils';

type Props = {
    /** Guarda a altura escolhida no browser, por tipo de página. */
    storageKey: string;
    /** Altura inicial (CSS), usada até a pessoa arrastar. */
    defaultHeight: string;
    minHeight?: number;
    className?: string;
    /** Em ecrã largo (lg) ocupa a altura do contentor (flex), sem pega. */
    fillOnLarge?: boolean;
    children: ReactNode;
};

const STEP = 40;

/**
 * Bloco de mapa com altura ajustável: arrasta-se a pega de baixo (ou setas
 * do teclado nela). Duplo clique volta à altura inicial. O MapLibre segue o
 * tamanho do contentor sozinho, por isso o mapa lá dentro só precisa de h-full.
 */
export function ResizableMapFrame({
    storageKey,
    defaultHeight,
    minHeight = 200,
    className,
    fillOnLarge = false,
    children,
}: Props) {
    const key = `james:map-height:${storageKey}`;
    const [height, setHeight] = useState<number | null>(() => readHeight(key));
    const frame = useRef<HTMLDivElement>(null);
    const drag = useRef<{ y: number; h: number } | null>(null);

    const maxHeight = () =>
        Math.max(minHeight, Math.round(window.innerHeight * 0.92));

    const apply = (value: number | null) => {
        const next =
            value === null
                ? null
                : Math.min(maxHeight(), Math.max(minHeight, Math.round(value)));
        setHeight(next);

        try {
            if (next === null) {
                localStorage.removeItem(key);
            } else {
                localStorage.setItem(key, String(next));
            }
        } catch {
            // Sem localStorage a altura vale só até sair da página.
        }
    };

    const onPointerDown = (event: PointerEvent<HTMLButtonElement>) => {
        event.preventDefault();
        event.currentTarget.setPointerCapture(event.pointerId);
        drag.current = {
            y: event.clientY,
            h: frame.current?.getBoundingClientRect().height ?? minHeight,
        };
    };

    const onPointerMove = (event: PointerEvent<HTMLButtonElement>) => {
        if (drag.current) {
            apply(drag.current.h + event.clientY - drag.current.y);
        }
    };

    const onPointerUp = () => {
        drag.current = null;
    };

    const onKeyDown = (event: KeyboardEvent<HTMLButtonElement>) => {
        const current =
            frame.current?.getBoundingClientRect().height ?? minHeight;

        if (event.key === 'ArrowDown') {
            event.preventDefault();
            apply(current + STEP);
        } else if (event.key === 'ArrowUp') {
            event.preventDefault();
            apply(current - STEP);
        }
    };

    const style: CSSProperties = {
        height: height === null ? defaultHeight : `${height}px`,
        minHeight,
    };

    return (
        <div className={cn('flex flex-col', className)}>
            <div
                ref={frame}
                className={cn(
                    'relative min-h-0',
                    // O `!` ganha à altura escolhida, que vai no style.
                    fillOnLarge && 'lg:h-auto! lg:min-h-0! lg:flex-1',
                )}
                style={style}
            >
                {children}
            </div>
            <button
                type="button"
                aria-label="Ajustar a altura do mapa (arrasta ou usa as setas; duplo clique repõe)"
                title="Arrasta para ajustar a altura do mapa"
                onPointerDown={onPointerDown}
                onPointerMove={onPointerMove}
                onPointerUp={onPointerUp}
                onPointerCancel={onPointerUp}
                onKeyDown={onKeyDown}
                onDoubleClick={() => apply(null)}
                className={cn(
                    'flex h-4 w-full shrink-0 cursor-row-resize touch-none items-center justify-center text-muted-foreground hover:bg-muted hover:text-foreground focus-visible:bg-muted focus-visible:outline-none',
                    fillOnLarge && 'lg:hidden',
                )}
            >
                <GripHorizontal className="size-4" />
            </button>
        </div>
    );
}

function readHeight(key: string): number | null {
    try {
        const value = Number(localStorage.getItem(key));

        return Number.isFinite(value) && value > 0 ? value : null;
    } catch {
        return null;
    }
}
