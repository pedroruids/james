import type { PoiGroup } from './itineraries';

export type PoiStatus = 'pending' | 'approved' | 'rejected';

export type PoiCategory = {
    id: number;
    slug: string;
    name: string;
    group: PoiGroup;
    icon: string | null;
};

export type PoiFeature = {
    type: 'Feature';
    id: number;
    geometry: { type: 'Point'; coordinates: [number, number] };
    properties: {
        id: number;
        name: string;
        description: string | null;
        category: string;
        category_name: string;
        group: PoiGroup;
        icon: string | null;
        status: PoiStatus;
        /** Carimba a credencial do peregrino. */
        stamps: boolean;
    };
};

export type PoiDetail = {
    id: number;
    name: string;
    description: string | null;
    address: string | null;
    website: string | null;
    phone: string | null;
    opening_hours: string | null;
    /** Carimba a credencial do peregrino. */
    stamps: boolean;
    /** Ficha gerida pelo dono do sítio. */
    managed: boolean;
    elevation_m: number | null;
    lat: number;
    lon: number;
    category: { id: number; slug: string; name: string; group: PoiGroup };
    source: 'admin' | 'community' | 'osm';
    status: PoiStatus;
    review_note: string | null;
    user: { id: number; name: string } | null;
    created_at: string | null;
};

export type RatingSummary = {
    average: number | null;
    count: number;
    mine: { stars: number; comment: string | null } | null;
    recent: {
        id: number;
        stars: number;
        comment: string | null;
        user: string;
        created_at: string | null;
    }[];
};

export type PoiClaimStatus = {
    status: 'pending' | 'approved' | 'rejected';
    review_note: string | null;
    created_at: string | null;
};
