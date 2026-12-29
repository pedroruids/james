import { alertIcons, alertLevels, alertSources } from '@/lib/weather';
import { cn } from '@/lib/utils';
import type { WeatherAlert } from '@/types';

/** Avisos de mau tempo, do pior para o menos mau, com quem os deu. */
export function WeatherAlerts({ alerts }: { alerts: WeatherAlert[] }) {
    if (alerts.length === 0) {
        return null;
    }

    return (
        <ul className="flex flex-col gap-2">
            {alerts.map((alert) => {
                const Icon = alertIcons[alert.kind];
                const level = alertLevels[alert.level];
                const source = alertSources[alert.source];

                return (
                    <li
                        key={alert.kind}
                        className={cn(
                            'flex gap-3 rounded-xl border p-3 text-sm',
                            level.className,
                        )}
                    >
                        <Icon className="mt-0.5 size-5 shrink-0" />
                        <div className="min-w-0">
                            <p className="font-semibold">
                                {alert.title}, {alert.when}
                            </p>
                            <p>{alert.advice}</p>
                            {alert.text && (
                                <p
                                    className="mt-1 text-muted-foreground"
                                    lang={
                                        alert.source === 'aemet'
                                            ? 'es'
                                            : undefined
                                    }
                                >
                                    {alert.text}
                                </p>
                            )}
                            <p className="mt-1 text-xs text-muted-foreground">
                                {alert.source !== 'james' &&
                                    `${level.label} · `}
                                {alert.area && `${alert.area} · `}
                                Fonte:{' '}
                                {source.url ? (
                                    <a
                                        href={source.url}
                                        target="_blank"
                                        rel="noreferrer"
                                        className="underline"
                                    >
                                        {source.label}
                                    </a>
                                ) : (
                                    source.label
                                )}
                            </p>
                        </div>
                    </li>
                );
            })}
        </ul>
    );
}
