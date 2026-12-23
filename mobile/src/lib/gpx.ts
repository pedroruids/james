export type GpxPoint = { segment: number; lat: number; lon: number; elevation: number | null; time: number };

/** GPX 1.1 com um `trkseg` por troço gravado (cada pausa abre um novo). */
export function buildGpx(name: string, points: GpxPoint[]): string {
    const segments: string[] = [];
    let current: number | null = null;

    for (const p of points) {
        if (p.segment !== current) {
            if (current !== null) {
                segments.push('</trkseg>');
            }
            segments.push('<trkseg>');
            current = p.segment;
        }

        const elevation = p.elevation === null ? '' : `<ele>${p.elevation.toFixed(1)}</ele>`;
        segments.push(
            `<trkpt lat="${p.lat.toFixed(7)}" lon="${p.lon.toFixed(7)}">${elevation}<time>${new Date(p.time).toISOString()}</time></trkpt>`,
        );
    }
    if (current !== null) {
        segments.push('</trkseg>');
    }

    return [
        '<?xml version="1.0" encoding="UTF-8"?>',
        '<gpx version="1.1" creator="james" xmlns="http://www.topografix.com/GPX/1/1">',
        `<trk><name>${escapeXml(name)}</name>`,
        ...segments,
        '</trk></gpx>',
        '',
    ].join('\n');
}

function escapeXml(text: string): string {
    return text
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        // Caracteres de controlo não são válidos em XML.
        .replace(/[\u0000-\u0008\u000b\u000c\u000e-\u001f]/g, '');
}
