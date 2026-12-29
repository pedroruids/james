import { useState } from 'react';
import { selectClass } from '@/components/itinerary-settings-fields';
import { Input } from '@/components/ui/input';
import { DayWeather } from '@/components/weather/day-weather';
import { useDayWeather } from '@/hooks/use-weather';
import { dateIn } from '@/lib/weather';
import { weather as trackWeather } from '@/routes/tracks';

const FORECAST_DAYS = 16;
const HOURS = Array.from({ length: 16 }, (_, i) => i + 5);

/** O tempo num trilho solto: escolhe-se o dia e a hora de saída. */
export function TrackWeather({ trackId }: { trackId: number }) {
    // Depois do meio-dia, o mais certo é ser para amanhã.
    const [date, setDate] = useState(() =>
        dateIn(new Date().getHours() >= 12 ? 1 : 0),
    );
    const [hour, setHour] = useState(8);
    const { data, state } = useDayWeather(
        trackWeather.url(trackId, { query: { dia: date, hora: hour } }),
    );

    return (
        <section className="flex flex-col gap-4 rounded-xl border p-4">
            <div className="flex flex-wrap items-end justify-between gap-3">
                <h2 className="font-display text-xl font-bold">
                    O tempo no trilho
                </h2>
                <div className="flex flex-wrap gap-2 text-sm">
                    <label className="flex items-center gap-2">
                        Dia
                        <Input
                            type="date"
                            className="w-auto"
                            min={dateIn(0)}
                            max={dateIn(FORECAST_DAYS - 1)}
                            value={date}
                            onChange={(e) =>
                                e.target.value && setDate(e.target.value)
                            }
                        />
                    </label>
                    <label className="flex items-center gap-2">
                        Saída
                        <select
                            className={selectClass}
                            value={hour}
                            onChange={(e) => setHour(Number(e.target.value))}
                        >
                            {HOURS.map((h) => (
                                <option key={h} value={h}>
                                    {h}h
                                </option>
                            ))}
                        </select>
                    </label>
                </div>
            </div>
            {data ? (
                <DayWeather weather={data} />
            ) : (
                <p className="min-h-24 text-sm text-muted-foreground">
                    {state === 'loading'
                        ? 'A ver a previsão…'
                        : 'Não consegui saber a previsão. Tenta daqui a uns minutos.'}
                </p>
            )}
        </section>
    );
}
