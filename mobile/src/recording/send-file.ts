import { File, Paths, UploadType } from 'expo-file-system';

/** `name` só faz falta na versão web: no telemóvel vai o nome do ficheiro. */
export type Upload = { uri: string; field: string; mimeType: string; name?: string };
export type Reply = { status: number; body: string };

/** Envia um ficheiro do telemóvel (multipart). Rejeita só se não houver resposta. */
export function uploadFile(url: string, { uri, field, mimeType }: Upload, fields: Record<string, string>, headers: Record<string, string>): Promise<Reply> {
    return new File(uri).upload(url, {
        httpMethod: 'POST',
        uploadType: UploadType.MULTIPART,
        fieldName: field,
        mimeType,
        parameters: fields,
        headers,
    });
}

/** Envia o GPX de uma gravação. */
export async function sendFile(url: string, contents: string, fields: Record<string, string>, headers: Record<string, string>): Promise<Reply> {
    const file = new File(Paths.cache, `${fields.client_ref}.gpx`);

    try {
        file.create({ overwrite: true });
        file.writeSync(contents);

        return await uploadFile(url, { uri: file.uri, field: 'file', mimeType: 'application/gpx+xml' }, fields, headers);
    } finally {
        if (file.exists) {
            file.delete();
        }
    }
}

/** Guarda uma cópia da foto até seguir: o sistema limpa a pasta temporária quando quer. */
export function keepPhoto(uri: string, ref: string): string {
    const extension = /\.(\w{3,4})$/.exec(uri)?.[1] ?? 'jpg';
    const copy = new File(Paths.document, `foto-${ref}.${extension}`);
    new File(uri).copySync(copy);

    return copy.uri;
}

export function forgetPhoto(uri: string): void {
    const file = new File(uri);
    if (file.exists) {
        file.delete();
    }
}
