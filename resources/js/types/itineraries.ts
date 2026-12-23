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

export type EntryType = 'note' | 'poi' | 'photo' | 'track';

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
export type MemberRole = 'viewer' | 'editor';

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

export type PoiGroup = 'dormir' | 'comer' | 'ver' | 'servicos';

export type ReusableTrack = {
    id: number;
    name: string;
    mine: boolean;
    distance_m: number;
    elevation_gain_m: number | null;
};

export type PoiCategoryOption = { id: number; name: string; group: PoiGroup };
