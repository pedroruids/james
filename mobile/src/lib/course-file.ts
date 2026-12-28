import { File, Paths } from 'expo-file-system';
import * as Sharing from 'expo-sharing';

import { ApiError, authHeaders } from './api';
import { API_URL } from './config';

export type CourseFormat = 'gpx' | 'fit';

/** Descarrega o percurso e abre o painel do telemóvel, para o dar à app do aparelho. */
export async function shareCourse(path: string, name: string, format: CourseFormat): Promise<void> {
    const file = new File(Paths.cache, `${name.normalize('NFD').replace(/[^\w ]+/g, '').trim().replace(/\s+/g, '-').toLowerCase() || 'percurso'}.${format}`);
    let status = 0;

    try {
        const response = await fetch(`${API_URL}/api/${path}/course.${format}`, { headers: authHeaders() });
        status = response.status;
        if (response.ok) {
            file.create({ overwrite: true });
            file.writeSync(new Uint8Array(await response.arrayBuffer()));
        }
    } catch {
        throw new ApiError('Sem ligação ao james. Confirma a rede e tenta outra vez.', 0);
    }
    if (status !== 200) {
        throw new ApiError('O james não conseguiu preparar o ficheiro. Tenta outra vez.', status);
    }

    await Sharing.shareAsync(file.uri, {
        mimeType: format === 'gpx' ? 'application/gpx+xml' : 'application/vnd.ant.fit',
        UTI: format === 'gpx' ? 'com.topografix.gpx' : undefined,
        dialogTitle: name,
    });
}
