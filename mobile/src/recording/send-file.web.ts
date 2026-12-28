export type Upload = { uri: string; field: string; mimeType: string; name?: string };
export type Reply = { status: number; body: string };

/** Versão web (só para desenvolvimento). */
export async function uploadFile(url: string, { uri, field, mimeType, name }: Upload, fields: Record<string, string>, headers: Record<string, string>): Promise<Reply> {
    return send(url, new Blob([await (await fetch(uri)).blob()], { type: mimeType }), field, name ?? 'foto.jpg', fields, headers);
}

export function sendFile(url: string, contents: string, fields: Record<string, string>, headers: Record<string, string>): Promise<Reply> {
    return send(url, new Blob([contents], { type: 'application/gpx+xml' }), 'file', 'gravacao.gpx', fields, headers);
}

async function send(url: string, file: Blob, field: string, name: string, fields: Record<string, string>, headers: Record<string, string>): Promise<Reply> {
    const form = new FormData();
    form.append(field, file, name);
    Object.entries(fields).forEach(([key, value]) => form.append(key, value));
    const response = await fetch(url, { method: 'POST', body: form, headers });

    return { status: response.status, body: await response.text() };
}

export const keepPhoto = (uri: string, _ref: string): string => uri;

export function forgetPhoto(_uri: string): void {}
