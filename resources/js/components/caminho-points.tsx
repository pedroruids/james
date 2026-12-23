import { TriangleAlert } from 'lucide-react';
import { formatDistance } from '@/lib/format';
import type { CaminhoPoint, CaminhoText } from '@/types';

/** Avisos de um Caminho ou de uma etapa, com o km onde ficam. */
export function CaminhoAlerts({
    points,
    showDay = false,
}: {
    points: CaminhoPoint[];
    showDay?: boolean;
}) {
    return (
        <ul className="flex flex-col gap-2">
            {points.map((point) => (
                <li
                    key={point.id}
                    className="flex gap-3 rounded-2xl border border-caminho bg-caminho/10 p-4"
                >
                    <TriangleAlert className="mt-0.5 size-5 shrink-0 text-variant" />
                    <div className="min-w-0">
                        <p className="font-semibold">{point.title}</p>
                        <p className="text-xs text-muted-foreground">
                            {place(point, showDay)}
                            {!point.confirmed && ' · Por confirmar no terreno'}
                        </p>
                        <p className="mt-1 text-sm">{point.body}</p>
                        <Source url={point.source_url} />
                    </div>
                </li>
            ))}
        </ul>
    );
}

/** O que ver, por ordem de passagem. */
export function CaminhoHighlights({
    points,
    showDay = false,
}: {
    points: CaminhoPoint[];
    showDay?: boolean;
}) {
    return (
        <ol className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
            {points.map((point) => (
                <li key={point.id} className="rounded-2xl bg-card p-4">
                    <p className="text-xs text-muted-foreground">
                        {place(point, showDay)}
                        {point.category && ` · ${point.category}`}
                    </p>
                    <p className="mt-1 font-display text-lg leading-tight font-bold">
                        {point.title}
                    </p>
                    <p className="mt-1 text-sm">{point.body}</p>
                    <Source url={point.source_url} />
                </li>
            ))}
        </ol>
    );
}

export function CaminhoTexts({ texts }: { texts: CaminhoText[] }) {
    return (
        <div className="grid gap-6 md:grid-cols-2">
            {texts.map((text) => (
                <article key={text.title} className="max-w-prose">
                    <h3 className="font-display text-lg font-bold">
                        {text.title}
                    </h3>
                    <p className="mt-1 whitespace-pre-line">{text.body}</p>
                    <Source
                        url={text.source_url ?? null}
                        label={text.source_label}
                    />
                </article>
            ))}
        </div>
    );
}

function place(point: CaminhoPoint, showDay: boolean): string {
    const km = `Km ${formatDistance(Math.max(point.at_m, 0)).replace(/ k?m$/, '')}`;
    const at = point.at_m < 1000 ? 'No início da etapa' : km;

    return showDay ? `Etapa ${point.day} · ${at}` : at;
}

function Source({ url, label }: { url: string | null; label?: string }) {
    return url ? (
        <a
            href={url}
            target="_blank"
            rel="noreferrer"
            className="mt-2 inline-block text-xs text-muted-foreground underline"
        >
            Fonte{label ? `: ${label}` : ''}
        </a>
    ) : null;
}
