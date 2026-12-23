export async function sendFile(
    url: string,
    contents: string,
    fields: Record<string, string>,
    headers: Record<string, string>,
): Promise<{ status: number; body: string }> {
    const form = new FormData();
    form.append('file', new Blob([contents], { type: 'application/gpx+xml' }), 'gravacao.gpx');
    Object.entries(fields).forEach(([key, value]) => form.append(key, value));
    const response = await fetch(url, { method: 'POST', body: form, headers });

    return { status: response.status, body: await response.text() };
}
