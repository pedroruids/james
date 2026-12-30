import type { IconName } from '@/components/icon';

import { dayOf } from './format';
import type { DayWeather, WeatherAlert, WeatherKind, WindSide } from './types';

/** Só texto e escolhas de ícone, iguais às do site (`resources/js/lib/weather.ts`). */

/** Nome e ícone de um código WMO. */
export function sky(code: number): { label: string; icon: IconName } {
    if (code >= 95) {
        return { label: 'Trovoada', icon: 'storm' };
    }
    if ([71, 73, 75, 77, 85, 86].includes(code)) {
        return { label: 'Neve', icon: 'snow' };
    }
    if ([56, 57, 66, 67].includes(code)) {
        return { label: 'Chuva gelada', icon: 'snow' };
    }
    if (code >= 80) {
        return { label: 'Aguaceiros', icon: 'rain' };
    }
    if (code >= 61) {
        return { label: code === 61 ? 'Chuva fraca' : 'Chuva', icon: 'rain' };
    }
    if (code >= 51) {
        return { label: 'Chuvisco', icon: 'rain' };
    }
    if (code >= 45) {
        return { label: 'Nevoeiro', icon: 'fog' };
    }
    if (code === 3) {
        return { label: 'Nublado', icon: 'cloud' };
    }

    return code === 2 ? { label: 'Algumas nuvens', icon: 'cloudSun' } : { label: 'Céu limpo', icon: 'sun' };
}

export const alertIcons: Record<WeatherKind, IconName> = {
    thunder: 'storm', rain: 'rain', wind: 'wind', snow: 'snow', heat: 'heat', cold: 'cold', fog: 'fog', dust: 'wind', avalanche: 'mountain', fire: 'fire',
};

export const alertLevels: Record<WeatherAlert['level'], { label: string; border: string; background: string }> = {
    yellow: { label: 'Aviso amarelo', border: '#F2B705', background: '#FEF8E6' },
    orange: { label: 'Aviso laranja', border: '#B4501C', background: '#F8EEE9' },
    red: { label: 'Aviso vermelho', border: '#B91C1C', background: '#F8E8E8' },
};

export const alertSources: Record<WeatherAlert['source'], { label: string; url: string | null }> = {
    ipma: { label: 'IPMA', url: 'https://www.ipma.pt/pt/otempo/prev-sam/' },
    aemet: { label: 'AEMET', url: 'https://www.aemet.es/es/eltiempo/prediccion/avisos' },
    james: { label: 'previsão, sem aviso oficial', url: null },
};

/** Contra a laranja e a favor a azul (par validado para daltónicos); o resto a cinzento. */
export const windSides: Record<WindSide, { label: string; color: string }> = {
    head: { label: 'Contra', color: '#B4501C' },
    tail: { label: 'A favor', color: '#2F7FB8' },
    side: { label: 'De lado', color: '#A3ABA5' },
    calm: { label: 'Quase sem vento', color: '#DADFDA' },
};

export function temperatures({ temp_min, temp_max }: { temp_min: number; temp_max: number }): string {
    return temp_min === temp_max ? `${temp_max}°` : `${temp_min}° a ${temp_max}°`;
}

export function millimetres(value: number): string {
    return `${String(Math.round(value * 10) / 10).replace('.', ',')} mm`;
}

/** O dia numa linha: "Chuva fraca, 8° a 14° · chuva 60%"; `null` sem previsão. */
export function dayLine({ summary }: DayWeather): string | null {
    return summary && `${sky(summary.code).label}, ${temperatures(summary)}${summary.rain_chance >= 20 ? ` · chuva ${summary.rain_chance}%` : ''}`;
}

/** Hoje (com `days`, daqui a esses dias), em AAAA-MM-DD na hora do telemóvel. */
export function dateIn(days: number, now = new Date()): string {
    const date = new Date(now.getFullYear(), now.getMonth(), now.getDate() + days);

    return [date.getFullYear(), String(date.getMonth() + 1).padStart(2, '0'), String(date.getDate()).padStart(2, '0')].join('-');
}

/** Dias inteiros de hoje até essa data. */
export function daysUntil(date: string, now = new Date()): number {
    return Math.round((Date.parse(date) - Date.parse(dateIn(0, now))) / (24 * 3600 * 1000));
}

const WEEKDAYS = ['domingo', 'segunda', 'terça', 'quarta', 'quinta', 'sexta', 'sábado'];

/** "Hoje, 30 de dezembro", "Amanhã, 31 de dezembro", "Sexta, 1 de janeiro". */
export function longDate(date: string, now = new Date()): string {
    const [year, month, day] = date.split('-').map(Number);
    const value = new Date(year, month - 1, day);
    const weekday = WEEKDAYS[value.getDay()];
    const name = ['Hoje', 'Amanhã'][daysUntil(date, now)] ?? weekday[0].toUpperCase() + weekday.slice(1);

    return `${name}, ${dayOf(value, value)}`;
}
