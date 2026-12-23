import { readZipEntries, readZipEntry } from '@/lib/zip';
import type { ZipEntry } from '@/lib/zip';

export type StravaActivity = {
    id: string;
    date: string;
    name: string;
    sport: string;
    description: string;
    entry: ZipEntry;
};

export type StravaArchive = {
    activities: StravaActivity[];
    /** Atividades sem ficheiro (escritas à mão, sem GPS). */
    withoutFile: number;
};

/** CSV com aspas, vírgulas e mudanças de linha dentro dos campos. */
export function parseCsv(text: string): string[][] {
    const rows: string[][] = [];
    let row: string[] = [];
    let field = '';
    let quoted = false;

    for (let i = 0; i < text.length; i++) {
        const char = text[i];

        if (quoted) {
            if (char !== '"') {
                field += char;
            } else if (text[i + 1] === '"') {
                field += '"';
                i++;
            } else {
                quoted = false;
            }
        } else if (char === '"') {
            quoted = true;
        } else if (char === ',') {
            row.push(field);
            field = '';
        } else if (char === '\n') {
            row.push(field);
            rows.push(row);
            row = [];
            field = '';
        } else if (char !== '\r') {
            field += char;
        }
    }

    if (field !== '' || row.length > 0) {
        row.push(field);
        rows.push(row);
    }

    return rows;
}

/**
 * Lê o activities.csv. Os cabeçalhos mudam com a língua da conta, por isso as
 * primeiras colunas (id, data, nome, modalidade, descrição) vão pela posição e
 * a do ficheiro reconhece-se pelo conteúdo ("activities/123.fit.gz").
 */
export async function readStravaArchive(file: Blob): Promise<StravaArchive> {
    const entries = await readZipEntries(file);
    const csv = entries.find((entry) =>
        /(^|\/)activities\.csv$/.test(entry.name),
    );

    if (!csv) {
        throw new Error(
            'Este zip não parece ser o arquivo do Strava: falta o activities.csv.',
        );
    }

    const root = csv.name.slice(0, -'activities.csv'.length);
    const byName = new Map(entries.map((entry) => [entry.name, entry]));
    const rows = parseCsv(await (await readZipEntry(file, csv)).text()).slice(
        1,
    );

    const activities: StravaActivity[] = [];
    let withoutFile = 0;

    for (const row of rows) {
        const [id, date, name, sport, description] = row;
        if (!/^\d+$/.test(id)) {
            continue;
        }

        const path = row.find((value) =>
            /^activities\/[^/]+\.(gpx|fit|tcx)(\.gz)?$/i.test(value),
        );
        const entry = path ? byName.get(root + path) : undefined;

        if (entry) {
            activities.push({
                id,
                date,
                name,
                sport: sport || 'Outra',
                description,
                entry,
            });
        } else {
            withoutFile++;
        }
    }

    return { activities, withoutFile };
}
