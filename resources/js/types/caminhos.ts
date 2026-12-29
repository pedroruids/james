export type TravelMode = 'foot' | 'bike';

export type CaminhoMode = {
    mode: TravelMode;
    /** Valor de `?modo=`. */
    param: string;
    label: string;
    stages: number;
    distance_m: number;
    /** `null` quando o Caminho não acaba em Santiago. */
    compostela_km: number | null;
    compostela: boolean;
};

/** Caminho de Santiago ou Grande Rota (GR). */
export type CaminhoKind = 'santiago' | 'gr';

export type CaminhoSummary = {
    slug: string;
    kind: CaminhoKind;
    name: string;
    starts_at: string;
    ends_at: string;
    summary: string;
    best_season: string | null;
    modes: CaminhoMode[];
};

export type UpcomingCaminho = {
    name: string;
    starts_at: string;
    km: number;
    foot: string | null;
    bike: string | null;
};

export type CaminhoText = {
    title: string;
    body: string;
    source_label?: string;
    source_url?: string;
};

export type CaminhoPoint = {
    id: number;
    kind: 'highlight' | 'alert';
    title: string;
    body: string;
    category: string | null;
    source_url: string | null;
    confirmed: boolean;
    lon: number;
    lat: number;
    leg_id: number;
    day: number;
    at_m: number;
};

export type StageService = {
    id: number;
    name: string;
    category_slug: string;
    category: string;
    stamps: boolean;
    away_m: number;
    at_m: number;
};
