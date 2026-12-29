import { Head, Link, router } from '@inertiajs/react';
import { SearchBox } from '@/components/search-box';
import { TrackMap } from '@/components/track-map';
import { formatDistance } from '@/lib/format';
import { explore } from '@/routes';
import { index as caminhosIndex, show as showCaminho } from '@/routes/caminhos';
import { show as showTrack } from '@/routes/tracks';
import type { CaminhoSummary, Track, TrackStart } from '@/types';

type Props = {
    caminhos: CaminhoSummary[];
    caminhosCount: number;
    starts: TrackStart[];
};

const NO_TRACKS: Track[] = [];

/** Primeira visita: o que se faz aqui, com o mapa e os Caminhos abertos a todos. */
export default function Welcome({ caminhos, caminhosCount, starts }: Props) {
    return (
        <>
            <Head title="Trilhos, Caminhos de Santiago e Grandes Rotas" />

            <section className="flex flex-col bg-forest text-white lg:flex-row">
                <div className="flex flex-col justify-center gap-5 px-4 py-10 md:px-8 lg:w-1/2 lg:py-14">
                    <h1 className="font-display text-4xl leading-[1.05] font-bold tracking-tight text-balance md:text-5xl">
                        Encontra o próximo trilho, leva-o contigo e conta como
                        foi
                    </h1>
                    <p className="max-w-[46ch] text-lg">
                        Trilhos a pé e de bicicleta, os Caminhos de Santiago e
                        Grandes Rotas com etapas, sítios para dormir e avisos.
                        Ver é livre. A conta serve para guardar, criar e
                        comentar.
                    </p>
                    <SearchBox
                        prominent
                        label="Onde queres ir?"
                        placeholder="Trilho, rota ou Caminho"
                        value={null}
                        onSearch={(q) =>
                            router.visit(
                                explore({ query: { q: q || undefined } }),
                            )
                        }
                    />
                </div>
                <TrackMap
                    tracks={NO_TRACKS}
                    starts={starts}
                    onPickStart={(id) => router.visit(showTrack(id))}
                    onPickGroup={() => router.visit(explore())}
                    className="h-72 shrink-0 text-foreground lg:h-auto lg:min-h-[29rem] lg:w-1/2"
                />
            </section>

            {caminhos.length > 0 && (
                <section className="flex flex-col gap-4 px-4 py-8 md:px-8">
                    <div className="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                        <h2 className="font-display text-xl font-bold">
                            Caminhos de Santiago e Grandes Rotas, prontos a
                            seguir
                        </h2>
                        <Link
                            href={caminhosIndex()}
                            className="font-semibold text-forest underline dark:text-primary"
                        >
                            {caminhosCount > caminhos.length
                                ? `Ver os ${caminhosCount}`
                                : 'Ver todos'}
                        </Link>
                    </div>
                    <ul className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                        {caminhos.map((caminho) => {
                            const plan = caminho.modes[0];

                            return (
                                <li key={caminho.slug}>
                                    <Link
                                        href={showCaminho(caminho.slug)}
                                        className="flex h-full flex-col gap-1 rounded-2xl border bg-card p-4 transition hover:border-forest"
                                    >
                                        <span className="font-display text-lg leading-tight font-bold">
                                            {caminho.name}
                                        </span>
                                        <span className="text-sm text-muted-foreground">
                                            Desde {caminho.starts_at}
                                        </span>
                                        {plan && (
                                            <span className="text-sm text-muted-foreground">
                                                {plan.stages} dias{' '}
                                                {plan.label.toLowerCase()} ·{' '}
                                                {formatDistance(
                                                    plan.distance_m,
                                                )}
                                            </span>
                                        )}
                                    </Link>
                                </li>
                            );
                        })}
                    </ul>
                </section>
            )}
        </>
    );
}
