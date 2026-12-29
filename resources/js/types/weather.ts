export type WeatherKind =
    | 'thunder'
    | 'rain'
    | 'wind'
    | 'snow'
    | 'heat'
    | 'cold'
    | 'fog'
    | 'dust'
    | 'avalanche'
    | 'fire';

export type WeatherAlert = {
    kind: WeatherKind;
    level: 'yellow' | 'orange' | 'red';
    title: string;
    advice: string;
    text: string | null;
    /** `james`: tirado da previsão, sem aviso oficial. */
    source: 'ipma' | 'aemet' | 'james';
    area: string | null;
    /** "das 15:00 às 18:00", "todo o dia". */
    when: string;
};

/** O tempo no sítio por onde se passa a essa hora. */
export type WeatherHour = {
    at_m: number;
    time: string;
    temp: number;
    feels: number;
    /** Código WMO. */
    code: number;
    rain_mm: number;
    rain_chance: number | null;
    wind: number;
    gust: number;
    /** De onde vem o vento, em graus. */
    wind_from: number;
};

export type WindSide = 'head' | 'tail' | 'side' | 'calm';

/** O vento para quem vai de bicicleta. */
export type RideWind = {
    head_m: number;
    tail_m: number;
    side_m: number;
    calm_m: number;
    pieces: { from_m: number; to_m: number; side: WindSide; speed: number }[];
    better_hour: number | null;
    better_reversed: boolean;
};

export type DayWeather = {
    date: string;
    status: 'ok' | 'later' | 'past' | 'unavailable';
    /** Só em `later`: quando passa a haver previsão. */
    available_from?: string;
    summary: {
        hour: number;
        code: number;
        temp_min: number;
        temp_max: number;
        rain_mm: number;
        rain_chance: number;
        wind: number;
        gust: number;
        sunrise: string | null;
        sunset: string | null;
        arrives_at: string;
        after_dark: boolean;
        /** Falso num trilho grande de mais para um dia. */
        complete: boolean;
    } | null;
    hours: WeatherHour[];
    wind: RideWind | null;
    alerts: WeatherAlert[];
};

export type StageWeather = DayWeather & { leg_id: number; day: number };

export type ClimateMonth = {
    temp_max: number;
    temp_min: number;
    rain_mm: number;
    rain_days: number;
    hot_days: number;
    frost_days: number;
};

export type ClimatePlace = {
    name: string;
    elevation_m: number | null;
    months: ClimateMonth[];
};
