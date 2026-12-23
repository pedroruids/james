export type LineStringGeometry = {
    type: 'LineString';
    coordinates: number[][]; // [lon, lat, altitude]
};

export type Bbox = [number, number, number, number];

export type Track = {
    id: number;
    name: string;
    description: string | null;
    activity_type: string;
    activity_label: string;
    visibility: 'public' | 'private';
    source_format: 'gpx' | 'fit' | 'tcx';
    points_count: number;
    distance_m: number;
    elevation_gain_m: number | null;
    elevation_loss_m: number | null;
    min_elevation_m: number | null;
    max_elevation_m: number | null;
    duration_s: number | null;
    started_at: string | null;
    created_at: string | null;
    user?: { id: number; name: string };
    /** Só na lista de trilhos. */
    seals_count?: number;
    bbox: Bbox | null;
    geometry?: LineStringGeometry;
};

export type SelectOption = { value: string; label: string };

export type Paginated<T> = {
    data: T[];
    links: {
        first: string | null;
        last: string | null;
        prev: string | null;
        next: string | null;
    };
    meta: { current_page: number; last_page: number; total: number };
};
