import { Head, Link } from '@inertiajs/react';
import {
    ChevronRight,
    Footprints,
    PenLine,
    Route as RouteIcon,
    Upload,
} from 'lucide-react';
import { create } from '@/routes';
import { index as caminhosIndex } from '@/routes/caminhos';
import { create as proposePlace } from '@/routes/pois';
import {
    create as uploadTrack,
    editor as drawTrack,
    index as tracksIndex,
    strava,
} from '@/routes/tracks';

const options = [
    {
        icon: Upload,
        title: 'Carregar um ficheiro',
        text: 'GPX, FIT ou TCX do teu aparelho. Se for grande, divides em dias.',
        href: uploadTrack.url(),
    },
    {
        icon: PenLine,
        title: 'Desenhar no mapa',
        text: 'Do zero, ou com troços de outros trilhos.',
        href: drawTrack.url(),
    },
    {
        icon: RouteIcon,
        title: 'Juntar trilhos numa rota',
        text: 'Escolhes trilhos teus ou públicos, um por dia.',
        href: tracksIndex.url({ query: { juntar: 1 } }),
    },
    {
        icon: Footprints,
        title: 'Fazer um Caminho de Santiago',
        text: 'Dizes de onde a onde e em quantos dias.',
        href: caminhosIndex.url(),
    },
];

/** O botão Criar: todas as maneiras de começar, num só lugar. */
export default function Create() {
    return (
        <>
            <Head title="Criar" />

            <div className="mx-auto flex w-full max-w-3xl flex-col gap-6 p-4 md:py-12">
                <header>
                    <h1 className="font-display text-3xl font-bold md:text-4xl">
                        O que queres criar?
                    </h1>
                    <p className="mt-1 text-muted-foreground">
                        Fica só para ti até decidires partilhar.
                    </p>
                </header>

                <ul className="flex flex-col gap-3">
                    {options.map(({ icon: Icon, title, text, href }) => (
                        <li key={title}>
                            <Link
                                href={href}
                                className="flex items-center gap-4 rounded-2xl border bg-card p-4 transition hover:border-forest"
                            >
                                <span className="flex size-13 shrink-0 items-center justify-center rounded-2xl bg-caminho/20 text-forest dark:text-primary">
                                    <Icon className="size-6" />
                                </span>
                                <span className="min-w-0 flex-1">
                                    <span className="block font-display text-lg leading-tight font-bold">
                                        {title}
                                    </span>
                                    <span className="text-muted-foreground">
                                        {text}
                                    </span>
                                </span>
                                <ChevronRight className="size-5 shrink-0 text-muted-foreground" />
                            </Link>
                        </li>
                    ))}
                </ul>

                <p className="text-muted-foreground">
                    Tens muitos trilhos no Strava?{' '}
                    <Link
                        href={strava()}
                        className="font-semibold text-forest underline dark:text-primary"
                    >
                        Importa-os de uma vez
                    </Link>
                    . Falta um café ou uma fonte no mapa?{' '}
                    <Link
                        href={proposePlace()}
                        className="font-semibold text-forest underline dark:text-primary"
                    >
                        Junta um sítio
                    </Link>
                    .
                </p>
            </div>
        </>
    );
}

Create.layout = { breadcrumbs: [{ title: 'Criar', href: create() }] };
