import { ArrowDown, Sunrise, Sunset } from 'lucide-react';
import type { ReactNode } from 'react';
import { RideWind } from '@/components/weather/ride-wind';
import { WeatherAlerts } from '@/components/weather/weather-alerts';
import { temperatures } from '@/components/weather/weather-badge';
import { daysUntil, longDate, sky } from '@/lib/weather';
import type { DayWeather as DayWeatherData } from '@/types';

/** A partir daqui (dias) a previsão muda muito. */
const UNSURE_DAYS = 7;

/** O tempo num dia de caminho: avisos, resumo e hora a hora, no sítio por onde se passa. */
export function DayWeather({ weather }: { weather: DayWeatherData }) {
    const { summary, hours, status } = weather;

    if (status === 'past') {
        return null;
    }

    if (status === 'later') {
        return (
            <Note>
                Ainda é cedo: a previsão para este dia aparece a partir de{' '}
                {longDate(weather.available_from!)}.
            </Note>
        );
    }

    const now = summary && sky(summary.code);

    return (
        <div className="flex flex-col gap-4">
            <WeatherAlerts alerts={weather.alerts} />

            {summary === null || now === null ? (
                <Note>
                    Não consegui saber a previsão. Volta a abrir a página daqui
                    a uns minutos.
                </Note>
            ) : (
                <>
                    <div className="flex items-center gap-3">
                        <now.icon className="size-10 shrink-0" />
                        <div>
                            <p className="font-display text-xl leading-tight font-bold">
                                {now.label},{' '}
                                {temperatures(
                                    summary.temp_min,
                                    summary.temp_max,
                                )}
                            </p>
                            <p className="text-sm text-muted-foreground">
                                {summary.rain_chance > 0
                                    ? `Chuva: ${summary.rain_chance}% de probabilidade${summary.rain_mm > 0 ? `, ${number(summary.rain_mm)} mm` : ''}`
                                    : 'Sem chuva'}{' '}
                                · Vento até {summary.wind} km/h, rajadas de{' '}
                                {summary.gust} km/h
                            </p>
                        </div>
                    </div>

                    <p className="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm">
                        {summary.sunrise && (
                            <span className="flex items-center gap-1.5">
                                <Sunrise className="size-4" /> Nasce às{' '}
                                {summary.sunrise}
                            </span>
                        )}
                        {summary.sunset && (
                            <span className="flex items-center gap-1.5">
                                <Sunset className="size-4" /> Põe-se às{' '}
                                {summary.sunset}
                            </span>
                        )}
                    </p>
                    {summary.after_dark && (
                        <p className="text-sm font-semibold">
                            {summary.complete
                                ? `Saindo às ${summary.hour}h chegas às ${summary.arrives_at}, já de noite.`
                                : 'Não dá para fazer num dia: aqui estão as primeiras horas.'}
                        </p>
                    )}

                    <div className="-mx-1 overflow-x-auto px-1">
                        <table className="w-full text-sm tabular-nums">
                            <caption className="pb-1 text-left text-muted-foreground">
                                Onde vais a cada hora, saindo às {summary.hour}h
                                e sem paragens
                            </caption>
                            <thead>
                                <tr className="border-b text-left text-xs text-muted-foreground">
                                    <th className="py-1 pr-2 font-medium">
                                        Hora
                                    </th>
                                    <th className="py-1 pr-2 font-medium">
                                        Km
                                    </th>
                                    <th className="py-1 pr-2 font-medium">
                                        Tempo
                                    </th>
                                    <th className="py-1 pr-2 font-medium">
                                        Chuva
                                    </th>
                                    <th className="py-1 font-medium">Vento</th>
                                </tr>
                            </thead>
                            <tbody>
                                {hours.map((hour) => {
                                    const at = sky(hour.code);

                                    return (
                                        <tr
                                            key={hour.time}
                                            className="border-b last:border-0"
                                        >
                                            <td className="py-1.5 pr-2 font-semibold">
                                                {hour.time}
                                            </td>
                                            <td className="py-1.5 pr-2">
                                                {Math.round(hour.at_m / 1000)}
                                            </td>
                                            <td className="py-1.5 pr-2">
                                                <span
                                                    className="flex items-center gap-1.5"
                                                    title={at.label}
                                                >
                                                    <at.icon className="size-4 shrink-0" />
                                                    <span className="sr-only">
                                                        {at.label}
                                                    </span>
                                                    {hour.temp}°
                                                </span>
                                            </td>
                                            <td className="py-1.5 pr-2">
                                                {hour.rain_mm > 0
                                                    ? `${number(hour.rain_mm)} mm`
                                                    : hour.rain_chance
                                                      ? `${hour.rain_chance}%`
                                                      : 'Não'}
                                            </td>
                                            <td className="py-1.5">
                                                <span className="flex items-center gap-1">
                                                    <ArrowDown
                                                        className="size-3.5 shrink-0"
                                                        style={{
                                                            transform: `rotate(${hour.wind_from}deg)`,
                                                        }}
                                                    />
                                                    {hour.wind} km/h
                                                </span>
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>

                    {weather.wind && (
                        <RideWind wind={weather.wind} hour={summary.hour} />
                    )}

                    <p className="text-xs text-muted-foreground">
                        {daysUntil(weather.date) >= UNSURE_DAYS &&
                            'Ainda falta mais de uma semana: isto pode mudar bastante. '}
                        Previsão:{' '}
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
                </>
            )}
        </div>
    );
}

function Note({ children }: { children: ReactNode }) {
    return <p className="text-sm text-muted-foreground">{children}</p>;
}

function number(value: number): string {
    return value.toLocaleString('pt-PT', { maximumFractionDigits: 1 });
}
