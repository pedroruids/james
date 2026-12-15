const numberPt = new Intl.NumberFormat('pt-PT', { maximumFractionDigits: 1 });

export function formatDistance(meters: number): string {
    return meters >= 1000
        ? `${numberPt.format(meters / 1000)} km`
        : `${Math.round(meters)} m`;
}

export function formatElevation(meters: number | null): string {
    return meters === null ? '—' : `${Math.round(meters)} m`;
}

export function formatDuration(seconds: number | null): string {
    if (seconds === null) {
        return '—';
    }

    const hours = Math.floor(seconds / 3600);
    const minutes = Math.round((seconds % 3600) / 60);

    return hours > 0
        ? `${hours} h ${String(minutes).padStart(2, '0')} min`
        : `${minutes} min`;
}
