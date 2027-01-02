import type { SealSummary } from './seals';
import type { Bbox, LineStringGeometry } from './tracks';

export type LegKind = 'stage' | 'optional';

export type ItineraryLeg = {
    id: number;
    kind: LegKind;
    position: number;
    day: number | null;
    label: string;
    name: string;
    alternative_to_id: number | null;
    alternative_to_label: string | null;
    track: {
        id: number;
        name: string;
        distance_m: number;
        elevation_gain_m: number | null;
        elevation_loss_m: number | null;
        max_elevation_m: number | null;
        bbox: Bbox | null;
        geometry: LineStringGeometry | null;
    };
};

export type EntryType = 'note' | 'poi' | 'photo' | 'track' | 'start' | 'end';

/** Trilho carregado que aparece no feed (entradas `track`). */
export type FeedTrack = {
    id: number;
    name: string;
    activity_type: string;
    activity_label: string;
    visibility: 'public' | 'private';
    distance_m: number;
    elevation_gain_m: number | null;
    duration_s: number | null;
    geometry: LineStringGeometry | null;
};

export type ItineraryEntry = {
    id: number;
    type: EntryType;
    title: string | null;
    body: string | null;
    /** Só nas entradas `start`: quando a pessoa começou a rota. */
    started_at: string | null;
    /** Só nas entradas `end`: quando a terminou. O motivo vem em `body`. */
    ended_at: string | null;
    leg_id: number | null;
    leg_label: string | null;
    lat: number | null;
    lon: number | null;
    poi: { id: number; name: string; category: string; status: string } | null;
    photo_url: string | null;
    track: FeedTrack | null;
    user: { id: number; name: string };
    can_delete: boolean;
    can_interact: boolean;
    can_seal: boolean;
    seals: SealSummary;
    comments: EntryComment[];
    created_at: string | null;
};

export type EntryComment = {
    id: number;
    body: string;
    user: { id: number; name: string };
    can_delete: boolean;
    can_seal: boolean;
    seals: SealSummary;
    created_at: string | null;
};

/** Entrada no feed do dashboard, com a rota (nula nos trilhos carregados) e a origem. */
export type DashboardFeedEntry = ItineraryEntry & {
    source: 'mine' | 'shared' | 'public';
    itinerary: { slug: string; name: string } | null;
};

export type ItineraryVisibility = 'public' | 'unlisted' | 'private';
export type FeedVisibility = 'route' | 'members';
/** Quem acompanha (`editor` também escreve no feed) e quem faz a rota (`companion`). */
export type MemberRole = 'viewer' | 'editor' | 'companion';

/** Quem faz a rota: o dono e os companheiros. */
export type CrewMember = {
    user: { id: number; name: string };
    owner: boolean;
    /** Entrada do feed que diz que começou: apagá-la anula o início. */
    entry_id: number | null;
    started_at: string | null;
    /** Entrada do feed que diz que terminou: apagá-la é continuar a rota. */
    end_id: number | null;
    ended_at: string | null;
    end_reason: string | null;
};

export type ItinerarySharing = {
    share_url: string | null;
    members: {
        id: number;
        role: MemberRole;
        user: { id: number; name: string; email: string };
    }[];
    invites: { id: number; role: MemberRole; uses: number; url: string }[];
};

export type ItinerarySummary = {
    id: number;
    slug: string;
    name: string;
    description: string | null;
    activity_type: string;
    activity_label: string;
    visibility: ItineraryVisibility;
    feed_visibility: FeedVisibility;
    user: { id: number; name: string } | null;
    /** AAAA-MM-DD */
    starts_on: string | null;
    created_at: string | null;
};

export type ItineraryListItem = ItinerarySummary & {
    stages_count: number;
    optional_count: number;
    distance_m: number;
    /** Só na lista de rotas. */
    seals_count?: number;
};

export type Itinerary = ItinerarySummary & {
    totals: {
        stages: number;
        optional: number;
        distance_m: number;
        elevation_gain_m: number;
    };
    legs: ItineraryLeg[];
    feed_hidden: boolean;
    entries: ItineraryEntry[];
    poi_groups: Record<number, Partial<Record<PoiGroup, number>>>;
};

/** Quanta ajuda se pede ao motor. */
export type EbikeAssist = 'eco' | 'tour' | 'turbo';

/** Bicicleta elétrica com que se faz a rota. */
export type Ebike = { battery_wh: number; assist: EbikeAssist };

export type PoiGroup = 'dormir' | 'comer' | 'ver' | 'servicos';

export type ReusableTrack = {
    id: number;
    name: string;
    mine: boolean;
    distance_m: number;
    elevation_gain_m: number | null;
};

export type PoiCategoryOption = { id: number; name: string; group: PoiGroup };

export type StopKind = 'sleep' | 'eat' | 'visit';

/** Paragem planeada: onde dormir, comer ou visitar. Só para o dono e os convidados. */
export type ItineraryStop = {
    id: number;
    leg_id: number | null;
    kind: StopKind;
    name: string;
    note: string | null;
    booking: 'todo' | 'done' | null;
    /** AAAA-MM-DD */
    remind_on: string | null;
    lat: number | null;
    lon: number | null;
    /** Metros desde o início da etapa. */
    at_m: number | null;
    /** Metros até ao trilho. */
    away_m: number | null;
    /** Metros que faltam para o fim do dia. */
    to_end_m: number | null;
    poi: {
        id: number;
        category: string;
        phone: string | null;
        website: string | null;
    } | null;
};

/** Sítio perto de uma etapa: um POI, ou um ponto a não perder do Caminho. */
export type NearbyPlace = {
    key: string;
    poi_id: number | null;
    name: string;
    group: PoiGroup;
    category: string;
    stamps: boolean;
    phone: string | null;
    website: string | null;
    /** Proposta minha ainda por aprovar. */
    pending: boolean;
    lat: number;
    lon: number;
    at_m: number;
    away_m: number;
};

/** Sítio que a pessoa juntou a um trilho. */
export type TrackPlace = {
    id: number;
    kind: StopKind;
    name: string;
    lat: number;
    lon: number;
    at_m: number;
    away_m: number;
    poi: { id: number; category: string } | null;
};

/** Antes de partir, no dia da partida, já a caminho ou terminada. */
export type RoutePhase = 'before' | 'departure' | 'started' | 'ended';

/** O que é comum a todas as partes da página de uma rota. */
export type RouteHeaderInfo = {
    phase: RoutePhase;
    can_edit: boolean;
    can_plan: boolean;
    has_people: boolean;
    /** Sítios do feed com local: também vão no ficheiro para o aparelho. */
    feed_places: { leg_id: number | null; poi_id: number | null }[];
};
