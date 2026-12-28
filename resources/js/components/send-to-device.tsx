import { Link } from '@inertiajs/react';
import {
    Copy,
    Download,
    ExternalLink,
    MapPin,
    Share,
    Watch,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import { selectClass } from '@/components/itinerary-settings-fields';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { devices } from '@/lib/devices';
import type { CourseFormat } from '@/lib/devices';
import { cn } from '@/lib/utils';

const STORAGE_KEY = 'james.device';

export type CourseOption = {
    key: string | number;
    label: string;
    /** Quantos sítios leva o ficheiro. */
    places: number;
    url: (format: CourseFormat) => string;
};

type Props = {
    /** Um percurso, ou os dias e variantes de uma rota. */
    courses: CourseOption[];
    initial?: string | number | null;
    /** Aberto a quem não tem conta: só assim outro site consegue ler o link. */
    isPublic: boolean;
    /** Onde se juntam sítios, para quem o pode fazer. */
    addPlaces?: { text: string } & ({ href: string } | { onClick: () => void });
    /** Botão pequeno, para listas: o nome do que se envia, para leitores de ecrã. */
    compactFor?: string;
    /** O botão mais importante da página. */
    prominent?: boolean;
};

/** Escolher o aparelho e levar para lá o percurso, com os passos de cada marca. */
export function SendToDevice({
    courses,
    initial,
    isPublic,
    addPlaces,
    compactFor,
    prominent = false,
}: Props) {
    const [open, setOpen] = useState(false);
    const [deviceKey, setDeviceKey] = useState(devices[0].key);
    const [methodKey, setMethodKey] = useState<string | null>(null);
    const [courseKey, setCourseKey] = useState<string | null>(null);
    const [canShare, setCanShare] = useState(false);

    useEffect(() => {
        const saved = readDevice();

        if (saved) {
            setDeviceKey(saved);
        }

        setCanShare(canShareFiles());
    }, []);

    const device = devices.find((d) => d.key === deviceKey) ?? devices[0];
    const method =
        device.methods.find((m) => m.key === methodKey) ?? device.methods[0];
    const course =
        courses.find((c) => String(c.key) === (courseKey ?? String(initial))) ??
        courses[0];

    if (!course) {
        return null;
    }

    const url = course.url(method.format);

    const pickDevice = (key: string) => {
        setDeviceKey(key);
        setMethodKey(null);
        saveDevice(key);
    };

    const copyLink = async () => {
        try {
            await navigator.clipboard.writeText(
                new URL(url, window.location.href).href,
            );
            toast.success('Link copiado.');
        } catch {
            toast.error('Não consegui copiar. Usa o ficheiro.');
        }
    };

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                {compactFor ? (
                    <Button
                        variant="outline"
                        size="sm"
                        className="shrink-0"
                        aria-label={`Enviar ${compactFor} para o dispositivo`}
                    >
                        <Watch /> Enviar
                    </Button>
                ) : (
                    <Button
                        variant={prominent ? 'default' : 'outline'}
                        className="h-11"
                    >
                        <Watch /> Enviar para o dispositivo
                    </Button>
                )}
            </DialogTrigger>
            <DialogContent className="max-h-[calc(100svh-2rem)] overflow-y-auto">
                <DialogHeader className="text-left">
                    <DialogTitle>Enviar para o dispositivo</DialogTitle>
                    <DialogDescription>Que aparelho usas?</DialogDescription>
                </DialogHeader>

                <div className="flex flex-wrap gap-1.5" role="group">
                    {devices.map((d) => (
                        <Choice
                            key={d.key}
                            pressed={d.key === device.key}
                            onClick={() => pickDevice(d.key)}
                        >
                            {d.name}
                        </Choice>
                    ))}
                </div>

                {courses.length > 1 && (
                    <label className="flex flex-col gap-1 text-sm font-medium">
                        Que dia
                        <select
                            className={cn(selectClass, 'h-11')}
                            value={String(course.key)}
                            onChange={(e) => setCourseKey(e.target.value)}
                        >
                            {courses.map((c) => (
                                <option key={c.key} value={String(c.key)}>
                                    {c.label}
                                </option>
                            ))}
                        </select>
                    </label>
                )}

                {device.methods.length > 1 && (
                    <div className="flex gap-1.5" role="group">
                        {device.methods.map((m) => (
                            <Choice
                                key={m.key}
                                pressed={m.key === method.key}
                                onClick={() => setMethodKey(m.key)}
                            >
                                {m.title}
                            </Choice>
                        ))}
                    </div>
                )}

                <div className="flex flex-wrap gap-2">
                    {canShare && method.format === 'gpx' ? (
                        <>
                            <Button onClick={() => void shareFile(url)}>
                                <Share /> Abrir na app
                            </Button>
                            <Button variant="outline" asChild>
                                <a href={url} download>
                                    <Download /> Guardar
                                </a>
                            </Button>
                        </>
                    ) : (
                        <Button asChild>
                            <a href={url} download>
                                <Download /> Descarregar{' '}
                                {method.format.toUpperCase()}
                            </a>
                        </Button>
                    )}
                    {method.byLink && isPublic && (
                        <Button
                            variant="outline"
                            onClick={() => void copyLink()}
                        >
                            <Copy /> Copiar link
                        </Button>
                    )}
                </div>

                <ol className="flex list-decimal flex-col gap-1.5 pl-5 text-sm">
                    {method.steps.map((step) => (
                        <li key={step}>{step}</li>
                    ))}
                </ol>

                {method.help && (
                    <a
                        href={method.help.url}
                        target="_blank"
                        rel="noreferrer"
                        className="flex items-center gap-1 self-start text-sm font-semibold text-forest hover:underline"
                    >
                        {method.help.label}{' '}
                        <ExternalLink className="size-3.5" />
                    </a>
                )}

                {(course.places > 0 || addPlaces) && (
                    <p className="flex gap-2 rounded-xl bg-accent p-3 text-sm">
                        <MapPin className="mt-0.5 size-4 shrink-0 text-forest" />
                        <span>
                            {course.places > 0 ? (
                                <>
                                    <strong>
                                        Leva {course.places}{' '}
                                        {course.places === 1
                                            ? 'sítio'
                                            : 'sítios'}
                                        .
                                    </strong>{' '}
                                    {method.places}
                                </>
                            ) : (
                                addPlaces &&
                                ('onClick' in addPlaces ? (
                                    <button
                                        type="button"
                                        onClick={() => {
                                            setOpen(false);
                                            addPlaces.onClick();
                                        }}
                                        className="font-semibold text-forest hover:underline"
                                    >
                                        {addPlaces.text}
                                    </button>
                                ) : (
                                    <Link
                                        href={addPlaces.href}
                                        className="font-semibold text-forest hover:underline"
                                    >
                                        {addPlaces.text}
                                    </Link>
                                ))
                            )}
                        </span>
                    </p>
                )}
            </DialogContent>
        </Dialog>
    );
}

function Choice({
    pressed,
    onClick,
    children,
}: {
    pressed: boolean;
    onClick: () => void;
    children: React.ReactNode;
}) {
    return (
        <button
            type="button"
            aria-pressed={pressed}
            onClick={onClick}
            className={cn(
                'min-h-10 rounded-full border px-4 text-sm font-semibold',
                pressed
                    ? 'border-forest bg-forest text-white'
                    : 'bg-card text-muted-foreground hover:text-foreground',
            )}
        >
            {children}
        </button>
    );
}

/** O Chrome não deixa partilhar GPX; o Safari do iPhone sim. */
function canShareFiles(): boolean {
    try {
        return (
            window.matchMedia('(pointer: coarse)').matches &&
            navigator.canShare?.({
                files: [
                    new File([''], 'percurso.gpx', {
                        type: 'application/gpx+xml',
                    }),
                ],
            }) === true
        );
    } catch {
        return false;
    }
}

async function shareFile(url: string): Promise<void> {
    try {
        const response = await fetch(url);

        if (!response.ok) {
            throw new Error(String(response.status));
        }

        const name =
            response.headers
                .get('Content-Disposition')
                ?.match(/filename="([^"]+)"/)?.[1] ?? 'percurso.gpx';
        const file = new File([await response.blob()], name, {
            type: 'application/gpx+xml',
        });

        await navigator.share({ files: [file] });
    } catch (error) {
        // Fechar o menu de partilha não é um erro.
        if (!(error instanceof DOMException && error.name === 'AbortError')) {
            toast.error('Não consegui abrir na app. Usa "Guardar".');
        }
    }
}

function readDevice(): string | null {
    try {
        return localStorage.getItem(STORAGE_KEY);
    } catch {
        return null;
    }
}

function saveDevice(key: string): void {
    try {
        localStorage.setItem(STORAGE_KEY, key);
    } catch {
        // Sem armazenamento, só não fica lembrado.
    }
}
