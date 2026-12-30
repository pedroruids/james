import { useState } from 'react';
import { cn } from '@/lib/utils';
import type { ClimatePlace } from '@/types';

const months = [
    'Janeiro',
    'Fevereiro',
    'Março',
    'Abril',
    'Maio',
    'Junho',
    'Julho',
    'Agosto',
    'Setembro',
    'Outubro',
    'Novembro',
    'Dezembro',
];

/** O tempo habitual em cada mês, para escolher quando ir. */
export function Climate({ places }: { places: ClimatePlace[] }) {
    const [index, setIndex] = useState(0);
    const place = places[index] ?? places[0];
    // A mesma escala em todos os sítios, para se poderem comparar.
    const all = places.flatMap((p) => p.months);
    const low = Math.floor(Math.min(...all.map((m) => m.temp_min)) / 5) * 5;
    const high = Math.ceil(Math.max(...all.map((m) => m.temp_max)) / 5) * 5;
    const at = (temp: number) => ((temp - low) / (high - low)) * 100;

    return (
        <div className="max-w-3xl">
            <div className="mb-3 flex flex-wrap gap-2">
                {places.map((p, i) => (
                    <button
                        key={p.name}
                        type="button"
                        aria-pressed={p === place}
                        onClick={() => setIndex(i)}
                        className={cn(
                            'min-h-10 rounded-full border px-4 text-sm font-semibold',
                            p === place
                                ? 'border-forest bg-forest text-white'
                                : 'bg-card',
                        )}
                    >
                        {p.name}
                        {p.elevation_m !== null && ` · ${p.elevation_m} m`}
                    </button>
                ))}
            </div>
            <div className="rounded-2xl border bg-card px-4 py-2">
                <table className="w-full text-sm tabular-nums">
                    <thead>
                        <tr className="border-b text-left text-xs text-muted-foreground">
                            <th className="py-2 pr-3 font-medium">Mês</th>
                            <th className="w-1/2 py-2 pr-3 font-medium">
                                Mínima e máxima, em média
                            </th>
                            <th className="py-2 font-medium">Dias de chuva</th>
                        </tr>
                    </thead>
                    <tbody>
                        {place.months.map((month, i) => (
                            <tr
                                key={months[i]}
                                className="border-b last:border-0"
                            >
                                <th className="py-2 pr-3 text-left font-semibold">
                                    <span className="sm:hidden">
                                        {months[i].slice(0, 3)}
                                    </span>
                                    <span className="hidden sm:inline">
                                        {months[i]}
                                    </span>
                                </th>
                                <td className="py-2 pr-3">
                                    <span className="flex items-center gap-2">
                                        <span className="w-8 text-right">
                                            {Math.round(month.temp_min)}°
                                        </span>
                                        <span className="relative h-2.5 flex-1 rounded-full bg-muted">
                                            <span
                                                className="absolute inset-y-0 rounded-full bg-variant"
                                                style={{
                                                    left: `${at(month.temp_min)}%`,
                                                    right: `${100 - at(month.temp_max)}%`,
                                                }}
                                            />
                                        </span>
                                        <span className="w-8">
                                            {Math.round(month.temp_max)}°
                                        </span>
                                    </span>
                                </td>
                                <td className="py-2">
                                    {month.rain_days}
                                    <span className="block text-xs text-muted-foreground">
                                        {[
                                            month.hot_days >= 3 &&
                                                `${month.hot_days} dias acima de 30°`,
                                            month.frost_days >= 3 &&
                                                `${month.frost_days} dias com gelo`,
                                        ]
                                            .filter(Boolean)
                                            .join(' · ')}
                                    </span>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            <p className="mt-2 text-xs text-muted-foreground">
                Médias de 2016 a 2025. Dados ERA5 do Copernicus, por{' '}
                <a
                    href="https://open-meteo.com/"
                    target="_blank"
                    rel="noreferrer"
                    className="underline"
                >
                    Open-Meteo.com
                </a>{' '}
                (CC BY 4.0).
            </p>
        </div>
    );
}
