import { authHeaders } from './api';
import { API_URL } from './config';

export type CourseFormat = 'gpx' | 'fit';

/** Versão web (só para desenvolvimento): descarrega o ficheiro. */
export async function shareCourse(path: string, name: string, format: CourseFormat): Promise<void> {
    const response = await fetch(`${API_URL}/api/${path}/course.${format}`, { headers: authHeaders() });
    const link = document.createElement('a');
    link.href = URL.createObjectURL(await response.blob());
    link.download = `${name}.${format}`;
    link.click();
}
