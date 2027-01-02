import { BatteryCharging, BatteryLow, BatteryWarning } from 'lucide-react';
import { batteryLevel, batteryPercent } from '@/lib/ebike';
import { cn } from '@/lib/utils';

/** Quanto da bateria gasta um dia, com aviso se for à justa ou não chegar. */
export function BatteryBadge({
    share,
    detail,
}: {
    share: number;
    /** O que se acrescenta ao aviso (onde acaba a bateria). */
    detail?: string;
}) {
    const level = batteryLevel(share);
    const Icon = {
        ok: BatteryCharging,
        tight: BatteryLow,
        over: BatteryWarning,
    }[level];

    return (
        <span
            className={cn(
                'flex items-start gap-1.5 text-xs',
                level === 'ok' && 'text-muted-foreground',
                level === 'tight' && 'font-semibold',
                level === 'over' && 'font-semibold text-variant',
            )}
        >
            <Icon className="size-4 shrink-0" />
            <span>
                {level === 'over'
                    ? `A bateria não chega: este dia pede cerca de ${batteryPercent(share)}.`
                    : level === 'tight'
                      ? `Bateria à justa: cerca de ${batteryPercent(share)}.`
                      : `Gasta cerca de ${batteryPercent(share)} da bateria.`}
                {detail && ` ${detail}`}
            </span>
        </span>
    );
}
