import { activityIcon } from '@/lib/activity-icons';
import { cn } from '@/lib/utils';

/** O ícone de uma atividade, num círculo da cor dela (igual ao do mapa). */
export function ActivityMark({
    type,
    className,
}: {
    type: string;
    className?: string;
}) {
    const { paths, color, ink } = activityIcon(type);

    return (
        <span
            aria-hidden
            className={cn(
                'inline-flex size-5 shrink-0 items-center justify-center rounded-full',
                className,
            )}
            style={{ backgroundColor: color }}
        >
            <svg
                viewBox="0 0 24 24"
                className="size-[62%]"
                fill="none"
                stroke={ink}
                strokeWidth={2.4}
                strokeLinecap="round"
                strokeLinejoin="round"
            >
                {paths.map((d) => (
                    <path key={d} d={d} />
                ))}
            </svg>
        </span>
    );
}
