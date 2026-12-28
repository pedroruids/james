/** Números e datas como se escrevem em Portugal. */

export function km(meters: number, digits = 1): string {
    return `${(meters / 1000).toFixed(digits).replace('.', ',')} km`;
}

/** "350 m" até 1 km, "1,2 km" a partir daí. */
export function shortDistance(meters: number): string {
    if (meters < 995) {
        return `${Math.max(0, Math.round(meters / 10) * 10)} m`;
    }

    return km(meters);
}

export function climb(meters: number | null | undefined): string {
    return `↑ ${thousands(Math.round(meters ?? 0))} m`;
}

export function thousands(value: number): string {
    return String(value).replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
}

/** "45 min", "4 h 52". */
export function duration(seconds: number): string {
    const minutes = Math.round(seconds / 60);

    return minutes < 60 ? `${minutes} min` : `${Math.floor(minutes / 60)} h ${String(minutes % 60).padStart(2, '0')}`;
}

/** Relógio da gravação: "12:05", "1:52:09". */
export function clock(seconds: number): string {
    const total = Math.max(0, Math.floor(seconds));
    const pad = (n: number) => String(n).padStart(2, '0');
    const hours = Math.floor(total / 3600);
    const rest = `${pad(Math.floor((total % 3600) / 60))}:${pad(total % 60)}`;

    return hours > 0 ? `${hours}:${rest}` : rest;
}

export function hour(date: Date): string {
    return `${String(date.getHours()).padStart(2, '0')}:${String(date.getMinutes()).padStart(2, '0')}`;
}

const MONTHS = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];

/** "agora", "há 5 min", "há 2 h", "ontem", "14 dez". */
export function ago(iso: string | null, now = new Date()): string {
    if (!iso) {
        return '';
    }

    const date = new Date(iso);
    const minutes = Math.floor((now.getTime() - date.getTime()) / 60000);

    if (minutes < 1) {
        return 'agora';
    }
    if (minutes < 60) {
        return `há ${minutes} min`;
    }

    const midnight = new Date(now.getFullYear(), now.getMonth(), now.getDate()).getTime();
    if (date.getTime() >= midnight) {
        return `há ${Math.floor(minutes / 60)} h`;
    }
    if (date.getTime() >= midnight - 24 * 3600 * 1000) {
        return 'ontem';
    }

    const year = date.getFullYear() === now.getFullYear() ? '' : ` ${date.getFullYear()}`;

    return `${date.getDate()} ${MONTHS[date.getMonth()]}${year}`;
}

/** Dia e hora: "28 dez às 08:05". */
export function moment(iso: string): string {
    const date = new Date(iso);

    return `${date.getDate()} ${MONTHS[date.getMonth()]} às ${hour(date)}`;
}

export function plural(count: number, one: string, many: string): string {
    return `${count} ${count === 1 ? one : many}`;
}

export function initial(name: string): string {
    return (name.trim()[0] ?? '?').toUpperCase();
}

const LONG_MONTHS = [
    'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro',
];

/** "3 de maio", com o ano se não for este. */
export function dayOf(date: Date, now = new Date()): string {
    const year = date.getFullYear() === now.getFullYear() ? '' : ` de ${date.getFullYear()}`;

    return `${date.getDate()} de ${LONG_MONTHS[date.getMonth()]}${year}`;
}

/** "Ana, João e Rui". */
export function names(list: string[]): string {
    return list.length < 2 ? (list[0] ?? '') : `${list.slice(0, -1).join(', ')} e ${list[list.length - 1]}`;
}

/** Quilómetros sem casas decimais: "246 km". */
export function wholeKm(meters: number): string {
    return `${thousands(Math.round(meters / 1000))} km`;
}
