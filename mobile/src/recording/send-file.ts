import { File, Paths, UploadType } from 'expo-file-system';

/** Envia o GPX como ficheiro (multipart). Rejeita só se não houver resposta. */
export async function sendFile(
    url: string,
    contents: string,
    fields: Record<string, string>,
    headers: Record<string, string>,
): Promise<{ status: number; body: string }> {
    const file = new File(Paths.cache, `${fields.client_ref}.gpx`);

    try {
        file.create({ overwrite: true });
        file.writeSync(contents);

        return await file.upload(url, {
            httpMethod: 'POST',
            uploadType: UploadType.MULTIPART,
            fieldName: 'file',
            mimeType: 'application/gpx+xml',
            parameters: fields,
            headers,
        });
    } finally {
        if (file.exists) {
            file.delete();
        }
    }
}
