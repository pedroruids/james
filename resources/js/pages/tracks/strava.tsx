import { Head, Link } from '@inertiajs/react';
import { useRef, useState } from 'react';
import StravaImportController from '@/actions/App/Http/Controllers/StravaImportController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { readStravaArchive } from '@/lib/strava-archive';
import type { StravaActivity, StravaArchive } from '@/lib/strava-archive';
import { readZipEntry } from '@/lib/zip';
import { create, index, strava } from '@/routes/tracks';

type Result = { created: number; duplicate: number; skipped: number };
type Failure = { name: string; message: string };

const emptyResult: Result = { created: 0, duplicate: 0, skipped: 0 };
const PARALLEL_UPLOADS = 3;

function xsrfToken(): string {
    const cookie = document.cookie
        .split('; ')
        .find((value) => value.startsWith('XSRF-TOKEN='));

    return cookie ? decodeURIComponent(cookie.slice('XSRF-TOKEN='.length)) : '';
}

/** Envia uma atividade e diz o que lhe aconteceu. */
async function upload(
    archive: File,
    activity: StravaActivity,
): Promise<keyof Result> {
    const body = new FormData();
    body.append('activity_id', activity.id);
    body.append('name', activity.name.slice(0, 250));
    body.append('description', activity.description.slice(0, 5000));
    body.append('sport', activity.sport.slice(0, 100));
    body.append(
        'file',
        await readZipEntry(archive, activity.entry),
        activity.entry.name.split('/').pop(),
    );

    const response = await fetch(StravaImportController.store.url(), {
        method: 'POST',
        headers: { Accept: 'application/json', 'X-XSRF-TOKEN': xsrfToken() },
        body,
    });
    const answer = (await response.json().catch(() => ({}))) as {
        status?: keyof Result;
        errors?: Record<string, string[]>;
    };

    if (!response.ok || !answer.status) {
        throw new Error(
            Object.values(answer.errors ?? {})[0]?.[0] ??
                `O servidor respondeu ${response.status}.`,
        );
    }

    return answer.status;
}

function countBySport(activities: StravaActivity[]): [string, number][] {
    const counts = new Map<string, number>();
    for (const { sport } of activities) {
        counts.set(sport, (counts.get(sport) ?? 0) + 1);
    }

    return [...counts].sort((a, b) => b[1] - a[1]);
}

export default function StravaImport() {
    const [file, setFile] = useState<File | null>(null);
    const [archive, setArchive] = useState<StravaArchive | null>(null);
    const [error, setError] = useState<string>();
    const [excluded, setExcluded] = useState<string[]>([]);
    const [state, setState] = useState<'idle' | 'running' | 'done'>('idle');
    const [result, setResult] = useState<Result>(emptyResult);
    const [failures, setFailures] = useState<Failure[]>([]);
    const [total, setTotal] = useState(0);
    const stopped = useRef(false);

    const chosen =
        archive?.activities.filter(
            (activity) => !excluded.includes(activity.sport),
        ) ?? [];
    const done =
        result.created + result.duplicate + result.skipped + failures.length;

    const open = async (selected: File | undefined) => {
        setFile(selected ?? null);
        setArchive(null);
        setError(undefined);
        setExcluded([]);
        setState('idle');

        if (!selected) {
            return;
        }

        try {
            setArchive(await readStravaArchive(selected));
        } catch (e) {
            setError(
                e instanceof Error ? e.message : 'Não foi possível abrir.',
            );
        }
    };

    const run = async () => {
        if (!file) {
            return;
        }

        const queue = [...chosen];
        stopped.current = false;
        setTotal(queue.length);
        setResult(emptyResult);
        setFailures([]);
        setState('running');

        const worker = async () => {
            while (!stopped.current) {
                const activity = queue.shift();
                if (!activity) {
                    return;
                }

                try {
                    const status = await upload(file, activity);
                    setResult((r) => ({ ...r, [status]: r[status] + 1 }));
                } catch (e) {
                    const message =
                        e instanceof Error ? e.message : 'Falhou o envio.';
                    setFailures((f) => [
                        ...f,
                        { name: activity.name, message },
                    ]);
                }
            }
        };

        await Promise.all(Array.from({ length: PARALLEL_UPLOADS }, worker));
        setState('done');
    };

    return (
        <>
            <Head title="Importar do Strava" />

            <div className="max-w-xl space-y-6 p-4">
                <Heading
                    title="Importar do Strava"
                    description="Traz os teus trilhos a partir do arquivo da tua conta. Entram todos como privados, e tu escolhes quais publicar."
                />

                <ol className="list-decimal space-y-1 pl-5 text-sm text-muted-foreground">
                    <li>
                        Em{' '}
                        <a
                            href="https://www.strava.com/athlete/download_my_account"
                            target="_blank"
                            rel="noreferrer"
                            className="font-medium text-forest hover:underline"
                        >
                            Strava, descarregar a conta
                        </a>
                        , carrega em "Request download".
                    </li>
                    <li>
                        Espera pelo email do Strava (pode demorar umas horas) e
                        descarrega o zip.
                    </li>
                    <li>Escolhe aqui o zip, sem o abrir.</li>
                </ol>

                <div className="grid gap-2">
                    <Label htmlFor="archive">Arquivo do Strava (.zip)</Label>
                    <Input
                        id="archive"
                        type="file"
                        accept=".zip,application/zip"
                        disabled={state === 'running'}
                        onChange={(e) => void open(e.target.files?.[0])}
                    />
                    <p className="text-xs text-muted-foreground">
                        O zip é lido no teu computador. Só os trilhos escolhidos
                        são enviados: fotografias e mensagens não saem daí.
                    </p>
                    <InputError message={error} />
                </div>

                {archive && (
                    <>
                        <fieldset
                            className="grid gap-2"
                            disabled={state === 'running'}
                        >
                            <legend className="mb-2 text-sm font-medium">
                                O que queres trazer?
                            </legend>
                            {countBySport(archive.activities).map(
                                ([sport, count]) => (
                                    <Label
                                        key={sport}
                                        className="flex items-center gap-2 font-normal"
                                    >
                                        <Checkbox
                                            checked={!excluded.includes(sport)}
                                            onCheckedChange={(checked) =>
                                                setExcluded((list) =>
                                                    checked
                                                        ? list.filter(
                                                              (s) =>
                                                                  s !== sport,
                                                          )
                                                        : [...list, sport],
                                                )
                                            }
                                        />
                                        <span>{sport}</span>
                                        <span className="text-muted-foreground tabular-nums">
                                            {count}
                                        </span>
                                    </Label>
                                ),
                            )}
                            {archive.withoutFile > 0 && (
                                <p className="text-xs text-muted-foreground">
                                    {archive.withoutFile} sem ficheiro de
                                    percurso ficam de fora.
                                </p>
                            )}
                        </fieldset>

                        <div className="flex gap-2">
                            <Button
                                onClick={() => void run()}
                                disabled={
                                    state === 'running' || chosen.length === 0
                                }
                            >
                                Importar {chosen.length}{' '}
                                {chosen.length === 1 ? 'trilho' : 'trilhos'}
                            </Button>
                            {state === 'running' && (
                                <Button
                                    variant="outline"
                                    onClick={() => {
                                        stopped.current = true;
                                    }}
                                >
                                    Parar
                                </Button>
                            )}
                        </div>
                    </>
                )}

                {state !== 'idle' && (
                    <section
                        className="space-y-2 rounded-xl border p-4 text-sm"
                        aria-live="polite"
                    >
                        <progress value={done} max={total} className="w-full" />
                        <p className="font-medium">
                            {state === 'running'
                                ? `A importar: ${done} de ${total}. Não feches esta página.`
                                : `Importação terminada: ${done} de ${total}.`}
                        </p>
                        <ul className="text-muted-foreground">
                            <li>Importados: {result.created}</li>
                            {result.duplicate > 0 && (
                                <li>Já cá estavam: {result.duplicate}</li>
                            )}
                            {result.skipped > 0 && (
                                <li>Sem percurso GPS: {result.skipped}</li>
                            )}
                            {failures.length > 0 && (
                                <li>
                                    Falharam: {failures.length}. Podes repetir:
                                    o que já entrou não se duplica.
                                </li>
                            )}
                        </ul>
                        {failures.length > 0 && (
                            <ul className="list-disc pl-5 text-xs text-muted-foreground">
                                {failures.slice(0, 10).map((failure, i) => (
                                    <li key={i}>
                                        {failure.name}: {failure.message}
                                    </li>
                                ))}
                            </ul>
                        )}
                        {state === 'done' && (
                            <Button asChild variant="outline" size="sm">
                                <Link href={index()}>Ver trilhos</Link>
                            </Button>
                        )}
                    </section>
                )}
            </div>
        </>
    );
}

StravaImport.layout = {
    breadcrumbs: [
        { title: 'Trilhos', href: index() },
        { title: 'Carregar', href: create() },
        { title: 'Strava', href: strava() },
    ],
};
