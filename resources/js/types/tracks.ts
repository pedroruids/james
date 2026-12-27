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

/** Onde começa um trilho (ícones do mapa em "Explorar trilhos"). */
export type TrackStart = {
    id: number;
    name: string;
    distance_m: number;
    activity_type: string;
    lon: number;
    lat: number;
};

export type TrackFilters = {
    q: string | null;
    activity: string | null;
    /** Em km: "10-25", "100-". */
    distance: string | null;
    /** Em metros. */
    climb: string | null;
    /** "lat,lon" de um sítio, com o nome em `place`. */
    near: string | null;
    place: string | null;
    mine: boolean;
    /** Falso: esconde as etapas dos Caminhos de Santiago. */
    caminhos: boolean;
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
