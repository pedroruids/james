import { Star } from 'lucide-react';
import { useState } from 'react';
import { cn } from '@/lib/utils';

/** Estrelas só para mostrar (ex.: 4,3). */
export function Stars({
    value,
    className,
}: {
    value: number;
    className?: string;
}) {
    return (
        <span
            className={cn('inline-flex items-center gap-0.5', className)}
            aria-label={`${value} de 5 estrelas`}
        >
            {[1, 2, 3, 4, 5].map((n) => (
                <Star
                    key={n}
                    className={cn(
                        'size-4',
                        value >= n - 0.25
                            ? 'fill-caminho text-caminho'
                            : 'text-muted-foreground/40',
                    )}
                />
            ))}
        </span>
    );
}

/** Escolher de 1 a 5 estrelas. */
export function StarInput({
    value,
    onChange,
}: {
    value: number;
    onChange: (value: number) => void;
}) {
    const [hover, setHover] = useState(0);
    const shown = hover || value;

    return (
        <div
            className="flex gap-1"
            role="radiogroup"
            aria-label="Estrelas"
            onMouseLeave={() => setHover(0)}
        >
            {[1, 2, 3, 4, 5].map((n) => (
                <button
                    key={n}
                    type="button"
                    role="radio"
                    aria-checked={value === n}
                    aria-label={`${n} ${n === 1 ? 'estrela' : 'estrelas'}`}
                    onMouseEnter={() => setHover(n)}
                    onClick={() => onChange(n)}
                >
                    <Star
                        className={cn(
                            'size-7 transition-colors',
                            shown >= n
                                ? 'fill-caminho text-caminho'
                                : 'text-muted-foreground/40',
                        )}
                    />
                </button>
            ))}
        </div>
    );
}
