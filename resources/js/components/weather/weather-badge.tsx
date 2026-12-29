import { TriangleAlert } from 'lucide-react';
import { sky } from '@/lib/weather';
import type { DayWeather } from '@/types';

/** O tempo de um dia numa linha, para as listas de dias. */
export function WeatherBadge({ weather }: { weather?: DayWeather }) {
    if (!weather || (!weather.summary && weather.alerts.length === 0)) {
        return null;
    }

    const { summary, alerts } = weather;
    const now = summary ? sky(summary.code) : null;

    return (
        <span className="mt-0.5 flex flex-wrap items-center gap-x-2 text-sm">
            {summary && now && (
                <span className="flex items-center gap-1.5">
                    <now.icon className="size-4 shrink-0" />
                    <span className="sr-only">{now.label},</span>
                    {temperatures(summary.temp_min, summary.temp_max)}
                    {summary.rain_chance >= 20 &&
                        ` · chuva ${summary.rain_chance}%`}
                </span>
            )}
            {alerts.length > 0 && (
                <span className="flex items-center gap-1 font-semibold text-variant dark:text-caminho">
                    <TriangleAlert className="size-4 shrink-0" />
                    {alerts.map((a) => a.title).join(', ')}
                </span>
            )}
        </span>
    );
}

export function temperatures(min: number, max: number): string {
    return min === max ? `${max}°` : `${min}° a ${max}°`;
}
