import {
    Cloud,
    CloudDrizzle,
    CloudFog,
    CloudLightning,
    CloudRain,
    CloudSnow,
    CloudSun,
    Flame,
    MountainSnow,
    Snowflake,
    Sun,
    ThermometerSun,
    Wind,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { WeatherAlert, WeatherKind, WindSide } from '@/types';

/** Nome e ícone de um código WMO. */
export function sky(code: number): { label: string; icon: LucideIcon } {
    if (code >= 95) {
        return { label: 'Trovoada', icon: CloudLightning };
    }

    if ([71, 73, 75, 77, 85, 86].includes(code)) {
        return { label: 'Neve', icon: CloudSnow };
    }

    if ([56, 57, 66, 67].includes(code)) {
        return { label: 'Chuva gelada', icon: CloudSnow };
    }

    if (code >= 80) {
        return { label: 'Aguaceiros', icon: CloudRain };
    }

    if (code >= 61) {
        return {
            label: code === 61 ? 'Chuva fraca' : 'Chuva',
            icon: CloudRain,
        };
    }

    if (code >= 51) {
        return { label: 'Chuvisco', icon: CloudDrizzle };
    }

    if (code >= 45) {
        return { label: 'Nevoeiro', icon: CloudFog };
    }

    if (code === 3) {
        return { label: 'Nublado', icon: Cloud };
    }

    return code === 2
        ? { label: 'Algumas nuvens', icon: CloudSun }
        : { label: 'Céu limpo', icon: Sun };
}

export const alertIcons: Record<WeatherKind, LucideIcon> = {
    thunder: CloudLightning,
    rain: CloudRain,
    wind: Wind,
    snow: Snowflake,
    heat: ThermometerSun,
    cold: Snowflake,
    fog: CloudFog,
    dust: Wind,
    avalanche: MountainSnow,
    fire: Flame,
};

export const alertLevels: Record<
    WeatherAlert['level'],
    { label: string; className: string }
> = {
    yellow: {
        label: 'Aviso amarelo',
        className: 'border-caminho bg-caminho/10',
    },
    orange: {
        label: 'Aviso laranja',
        className: 'border-variant bg-variant/10',
    },
    red: { label: 'Aviso vermelho', className: 'border-red-700 bg-red-700/10' },
};

export const alertSources: Record<
    WeatherAlert['source'],
    { label: string; url: string | null }
> = {
    ipma: { label: 'IPMA', url: 'https://www.ipma.pt/pt/otempo/prev-sam/' },
    aemet: {
        label: 'AEMET',
        url: 'https://www.aemet.es/es/eltiempo/prediccion/avisos',
    },
    james: { label: 'previsão, sem aviso oficial', url: null },
};

/** Contra a laranja e a favor a azul (par validado para daltónicos); o resto a cinzento. */
export const windSides: Record<WindSide, { label: string; className: string }> =
    {
        head: { label: 'Contra', className: 'bg-[#b4501c] dark:bg-[#d9713a]' },
        tail: {
            label: 'A favor',
            className: 'bg-[#2f7fb8] dark:bg-[#4a93cc]',
        },
        side: { label: 'De lado', className: 'bg-muted-foreground/50' },
        calm: { label: 'Quase sem vento', className: 'bg-muted-foreground/20' },
    };

/** AAAA-MM-DD em "sábado, 3 de janeiro". */
export function longDate(date: string): string {
    const [year, month, day] = date.split('-').map(Number);

    return new Date(year, month - 1, day).toLocaleDateString('pt-PT', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
    });
}

/** Hoje (com `days`, daqui a esses dias), em AAAA-MM-DD na hora de quem vê. */
export function dateIn(days: number): string {
    const now = new Date();
    const date = new Date(now.getFullYear(), now.getMonth(), now.getDate());
    date.setDate(date.getDate() + days);

    return [
        date.getFullYear(),
        String(date.getMonth() + 1).padStart(2, '0'),
        String(date.getDate()).padStart(2, '0'),
    ].join('-');
}

/** Dias inteiros de hoje até essa data. */
export function daysUntil(date: string): number {
    return Math.round(
        (Date.parse(date) - Date.parse(dateIn(0))) / (24 * 3600 * 1000),
    );
}
