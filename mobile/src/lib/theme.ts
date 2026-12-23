/** Cores e letras do design (canvas "james: design da app e da web", página App). */
export const colors = {
    forest: '#1E4634',
    caminho: '#F2B705',
    variant: '#B4501C',
    ink: '#17211B',
    text: '#2C3630',
    muted: '#4E5A53',
    background: '#F5F7F2',
    surface: '#FFFFFF',
    chip: '#EEF1EA',
    track: '#E8EDE3',
    line: '#E3E8DE',
    border: '#C9D0C5',
    mapGround: '#E9EDE3',
    contour: '#D3DACB',
    onForest: '#CFE3D6',
    danger: '#8A3B12',
    position: '#2F6FDB',
    // Co-piloto (fundo escuro, para se ler ao sol)
    night: '#0F1A14',
    nightCard: '#1A2A21',
    nightText: '#F3F5F1',
    nightMuted: '#B8C4BC',
    nightBorder: '#3C5446',
    recording: '#FF6B5B',
} as const;

export const fonts = {
    regular: 'Inter_400Regular',
    medium: 'Inter_500Medium',
    semibold: 'Inter_600SemiBold',
    bold: 'Inter_700Bold',
    display: 'SpaceGrotesk_700Bold',
} as const;

export const activities = [
    { value: 'hiking', label: 'Caminhada', mode: 'foot' },
    { value: 'walking', label: 'Passeio a pé', mode: 'foot' },
    { value: 'pilgrimage', label: 'Peregrinação', mode: 'foot' },
    { value: 'running', label: 'Corrida / trail', mode: 'foot' },
    { value: 'mtb', label: 'BTT', mode: 'bike' },
    { value: 'gravel', label: 'Gravel', mode: 'bike' },
    { value: 'road', label: 'Estrada', mode: 'bike' },
    { value: 'other', label: 'Outro', mode: 'foot' },
] as const;

const ACTIVITY_COLORS: Record<string, string> = {
    mtb: '#B4501C',
    gravel: '#A34516',
    road: '#2F5DA8',
    pilgrimage: '#8A6400',
};

export function activityColor(type: string): string {
    return ACTIVITY_COLORS[type] ?? colors.forest;
}

export function modeOf(activityType: string): 'foot' | 'bike' {
    return activities.find((a) => a.value === activityType)?.mode ?? 'foot';
}

/** Camadas do "À minha volta". "Beber" sai do grupo "comer" da API. */
export const poiTabs = [
    { key: 'dormir', name: 'Dormir', color: '#2F5DA8' },
    { key: 'comer', name: 'Comer', color: '#B4501C' },
    { key: 'beber', name: 'Beber', color: '#7A4FA3' },
    { key: 'ver', name: 'Ver', color: '#1E6B3A' },
    { key: 'servicos', name: 'Serviços', color: '#4E5A53' },
] as const;

export type PoiTab = (typeof poiTabs)[number]['key'];

export function poiTab(group: string, category: string): PoiTab {
    if (category === 'cafe' || category === 'agua') {
        return 'beber';
    }

    return poiTabs.some((t) => t.key === group) ? (group as PoiTab) : 'servicos';
}

export function poiColor(group: string, category: string): string {
    const key = poiTab(group, category);

    return poiTabs.find((t) => t.key === key)!.color;
}
