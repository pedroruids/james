/** Respostas da API do james (ver routes/api.php e os presenters do Laravel). */

export type LngLat = [number, number];
/** [longitude, latitude, altitude em metros] */
export type Coordinate = [number, number, number?];
export type Bounds = [west: number, south: number, east: number, north: number];

export type LineString = { type: 'LineString'; coordinates: Coordinate[] };

export type Person = { id: number; name: string };

export type Me = Person & {
    email: string;
    stats: { tracks: number; itineraries: number; distance_m: number; elevation_gain_m: number };
    unread_notifications: number;
};

export type Seals = { count: number; mine: boolean; recent: string[] };

export type Track = {
    id: number;
    name: string;
    description: string | null;
    activity_type: string;
    activity_label: string;
    visibility: 'public' | 'private';
    distance_m: number;
    elevation_gain_m: number | null;
    elevation_loss_m: number | null;
    min_elevation_m: number | null;
    max_elevation_m: number | null;
    duration_s: number | null;
    started_at: string | null;
    created_at: string | null;
    user?: Person;
    seals_count?: number;
    /** O dia da rota em que foi feito; só nas listas da própria pessoa (`mine=1`). */
    made_for?: { slug: string; name: string; day: number | null } | null;
    bbox: Bounds | null;
    geometry?: LineString;
};

/** O que volta depois de enviar um trilho. */
export type SavedTrack = Pick<Track, 'id' | 'name' | 'activity_type' | 'visibility' | 'distance_m' | 'elevation_gain_m' | 'duration_s' | 'started_at'>;

/** Um dia das minhas rotas a que um trilho pode pertencer. */
export type DayMatch = {
    itinerary: { slug: string; name: string; activity_type: string };
    leg_id: number;
    day: number;
    leg_name: string;
    distance_m: number;
    share: number;
    same_date: boolean;
};

export type TrackPage = { data: Track[]; meta: { current_page: number; last_page: number; total: number } };
export type TrackDetail = { data: Track; meta: { seals: Seals; can_seal: boolean } };

export type RouteVisibility = 'public' | 'unlisted' | 'private';

export type Itinerary = {
    id: number;
    slug: string;
    name: string;
    description: string | null;
    activity_type: string;
    activity_label: string;
    visibility: RouteVisibility;
    feed_visibility?: 'route' | 'members';
    starts_on?: string | null;
    user: Person | null;
    stages_count: number;
    optional_count: number;
    distance_m: number;
    seals_count?: number;
};

export type Leg = {
    id: number;
    kind: 'stage' | 'optional';
    day: number | null;
    label: string;
    name: string;
    alternative_to_label: string | null;
    track: {
        id: number;
        name: string;
        distance_m: number;
        elevation_gain_m: number | null;
        elevation_loss_m: number | null;
        max_elevation_m: number | null;
        bbox: Bounds | null;
        geometry: LineString;
    };
};

export type ItineraryDetail = {
    data: Omit<Itinerary, 'stages_count' | 'optional_count' | 'distance_m'> & {
        totals: { stages: number; optional: number; distance_m: number; elevation_gain_m: number };
        legs: Leg[];
        feed_hidden: boolean;
        entries: Entry[];
        /** Vem como lista vazia quando não há POIs. */
        poi_groups: Record<string, Partial<Record<PoiGroup, number>>> | [];
    };
    meta: {
        seals: Seals;
        can_seal: boolean;
        can_post: boolean;
        can_start: boolean;
        /** Quem faz a rota; null para quem não foi convidado. */
        crew: CrewMember[] | null;
        /** Plano oficial de um Caminho. */
        caminho: { slug: string; name: string; kind: 'santiago' | 'gr'; param: string } | null;
        can_edit: boolean;
        /** Onde se dorme e come; null para quem não foi convidado, como os membros. */
        stops: Stop[] | null;
        members: Member[] | null;
        done: DoneLeg[];
    };
};

export type MemberRole = 'viewer' | 'editor' | 'companion';
export type Member = { user: Person; role: MemberRole; role_label: string };

/** O que já se fez de um dia: o próprio, para quem faz a rota, ou o do dono. */
export type DoneLeg = {
    leg_id: number;
    done: boolean;
    distance_m: number;
    elevation_gain_m: number;
    duration_s: number;
    date: string | null;
    track_ids: number[];
};

export type StopKind = 'sleep' | 'eat' | 'visit';

export type Stop = {
    id: number;
    leg_id: number | null;
    kind: StopKind;
    name: string;
    note: string | null;
    booking: 'todo' | 'done' | null;
    lat: number | null;
    lon: number | null;
    at_m: number | null;
    away_m: number | null;
    to_end_m: number | null;
    poi: { id: number; category: string; phone: string | null; website: string | null } | null;
};

/** Um sítio perto de uma etapa, para escolher. */
export type Nearby = {
    key: string;
    poi_id: number | null;
    name: string;
    group: PoiGroup;
    category: string;
    stamps: boolean;
    lat: number;
    lon: number;
    at_m: number;
    away_m: number;
};

/** A rota que está a decorrer, ou a próxima (GET /api/home). */
export type NextRoute = {
    phase: 'ongoing' | 'upcoming';
    itinerary: Itinerary;
    started: boolean;
    day: number;
    leg: { id: number; name: string; distance_m: number; elevation_gain_m: number | null };
    sleep: string | null;
    nights_missing: number;
    /** Hoje já se andou: o dia que se mostra é o de amanhã. */
    done_today: boolean;
    done_m: number;
};

export type Caminho = {
    id: number;
    slug: string;
    kind: 'santiago' | 'gr';
    name: string;
    starts_at: string;
    ends_at: string;
    summary: string;
    modes: { mode: 'foot' | 'bike'; param: string; label: string; plan: string; stages: number; distance_m: number }[];
};

export type PoiCategory = { id: number; slug: string; name: string; group: PoiGroup };

/** O dono ou um companheiro, e quando começou e terminou a rota. */
export type CrewMember = { user: Person; owner: boolean; entry_id: number | null; started_at: string | null; ended_at: string | null };

export type Comment = {
    id: number;
    body: string;
    user: Person;
    seals: Seals;
    can_seal: boolean;
    can_delete: boolean;
    created_at: string | null;
};

export type Entry = {
    id: number;
    type: 'note' | 'poi' | 'photo' | 'track';
    title: string | null;
    body: string | null;
    /** Preenchido quando a publicação diz que a pessoa começou a rota (vem com o tipo `note`). */
    started_at: string | null;
    /** O mesmo para o fim da rota; o motivo vem em `body`. */
    ended_at: string | null;
    leg_id: number | null;
    leg_label: string | null;
    lat: number | null;
    lon: number | null;
    poi: { id: number; name: string; category: string; status: string } | null;
    photo_url: string | null;
    track: {
        id: number;
        name: string;
        activity_label: string;
        distance_m: number;
        elevation_gain_m: number | null;
        duration_s: number | null;
        geometry: LineString | null;
    } | null;
    user: Person;
    can_interact: boolean;
    can_seal: boolean;
    seals: Seals;
    comments: Comment[];
    created_at: string | null;
    /** Só no feed geral. */
    source?: 'mine' | 'shared' | 'public';
    itinerary?: { slug: string; name: string } | null;
};

export type Page<T> = { data: T[]; next_page: number | null };

export type Notification = {
    id: string;
    kind: 'entry' | 'comment' | 'invite' | 'companion' | 'joined' | 'start' | 'seal' | 'booking';
    target?: 'entry' | 'comment' | 'itinerary' | 'track';
    actor: Person;
    itinerary: { slug: string; name: string } | null;
    track: { id: number; name: string } | null;
    title: string | null;
    excerpt: string | null;
    started_at?: string;
    /** Preenchido quando a pessoa terminou a rota (vem com `kind` entry). */
    ended_at?: string;
    /** Mau tempo no dia seguinte, na véspera (vem com `kind` entry). */
    alerts?: { kind: string; level: 'yellow' | 'orange' | 'red' }[];
    read: boolean;
    created_at: string | null;
};

/** A chuva nas próximas duas horas, em minutos a contar de agora. */
export type RainAhead = {
    /** Falso quando não se conseguiu saber. */
    known: boolean;
    starts_in_min: number | null;
    /** `null` com chuva: dura mais de duas horas. */
    ends_in_min: number | null;
    heavy: boolean;
    thunder: boolean;
};

export type WeatherKind = 'thunder' | 'rain' | 'wind' | 'snow' | 'heat' | 'cold' | 'fog' | 'dust' | 'avalanche' | 'fire';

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

export type WindSide = 'head' | 'tail' | 'side' | 'calm';

/** O tempo num dia, no sítio por onde se passa a cada hora (`App\Weather\DayForecast`). */
export type DayWeather = {
    date: string;
    status: 'ok' | 'later' | 'past' | 'unavailable';
    /** Só em `later`: quando passa a haver previsão. */
    available_from?: string;
    summary: {
        hour: number;
        /** Código WMO. */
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
    hours: {
        at_m: number; time: string; temp: number; code: number; rain_mm: number; rain_chance: number | null; wind: number;
        /** De onde vem o vento, em graus. */
        wind_from: number;
    }[];
    /** Só de bicicleta. */
    wind: {
        head_m: number; tail_m: number; side_m: number; calm_m: number;
        pieces: { from_m: number; to_m: number; side: WindSide; speed: number }[];
        better_hour: number | null;
        better_reversed: boolean;
    } | null;
    alerts: WeatherAlert[];
};

/** Um por dia da rota com data; vazio sem data de partida. */
export type RouteWeather = { days: (DayWeather & { leg_id: number; day: number })[] };

export type PoiGroup = 'dormir' | 'comer' | 'ver' | 'servicos';

export type PoiFeature = {
    type: 'Feature';
    id: number;
    geometry: { type: 'Point'; coordinates: LngLat };
    properties: {
        id: number;
        name: string;
        description: string | null;
        category: string;
        category_name: string;
        group: PoiGroup;
        stamps: boolean;
    };
};

export type PoiCollection = { type: 'FeatureCollection'; features: PoiFeature[] };

export type PoiDetail = {
    data: {
        id: number;
        name: string;
        description: string | null;
        address: string | null;
        website: string | null;
        phone: string | null;
        opening_hours: string | null;
        stamps: boolean;
        lat: number;
        lon: number;
        category: { id: number; slug: string; name: string; group: PoiGroup };
        ratings: { average: number | null; count: number };
    };
};
