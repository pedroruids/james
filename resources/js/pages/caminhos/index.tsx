import { Head, Link } from '@inertiajs/react';
import { ModeSwitch } from '@/components/mode-switch';
import { Badge } from '@/components/ui/badge';
import { formatDistance } from '@/lib/format';
import { index, show } from '@/routes/caminhos';
import type { CaminhoSummary, TravelMode, UpcomingCaminho } from '@/types';

type Props = {
    caminhos: CaminhoSummary[];
    upcoming: UpcomingCaminho[];
    mode: TravelMode;
};

export default function CaminhosIndex({ caminhos, upcoming, mode }: Props) {
    return (
        <>
            <Head title="Caminhos de Santiago" />

            <div className="flex flex-col gap-8 p-4 md:p-6">
                <header className="flex flex-wrap items-end justify-between gap-4">
                    <div className="max-w-2xl">
                        <h1 className="font-display text-3xl font-bold">
                            Caminhos de Santiago
                        </h1>
                        <p className="mt-1 text-muted-foreground">
                            Etapas prontas a seguir, história e avisos. Escolhe
                            um Caminho e fica com uma rota tua, que podes mudar
                            à vontade.
                        </p>
                    </div>
                    <ModeSwitch
                        mode={mode}
                        href={(modo) => index.url({ query: { modo } })}
                    />
                </header>

                {caminhos.length > 0 && (
                    <ul className="grid gap-4 lg:grid-cols-2">
                        {caminhos.map((caminho) => {
                            const plan = caminho.modes.find(
                                (m) => m.mode === mode,
                            );

                            return (
                                <li key={caminho.slug}>
                                    <Link
                                        href={show(caminho.slug)}
                                        className="flex h-full flex-col gap-4 rounded-2xl border-2 border-forest bg-card p-6 transition hover:border-caminho"
                                    >
                                        <div>
                                            <p className="text-sm text-muted-foreground">
                                                {caminho.starts_at} →{' '}
                                                {caminho.ends_at}
                                            </p>
                                            <h2 className="font-display text-2xl leading-tight font-bold">
                                                {caminho.name}
                                            </h2>
                                        </div>
                                        <p>{caminho.summary}</p>
                                        {plan && (
                                            <dl className="mt-auto flex gap-8">
                                                <div>
                                                    <dt className="text-sm text-muted-foreground">
                                                        Distância
                                                    </dt>
                                                    <dd className="font-display text-xl font-bold">
                                                        {formatDistance(
                                                            plan.distance_m,
                                                        )}
                                                    </dd>
                                                </div>
                                                <div>
                                                    <dt className="text-sm text-muted-foreground">
                                                        Dias{' '}
                                                        {plan.label.toLowerCase()}
                                                    </dt>
                                                    <dd className="font-display text-xl font-bold">
                                                        {plan.stages}
                                                    </dd>
                                                </div>
                                            </dl>
                                        )}
                                    </Link>
                                </li>
                            );
                        })}
                    </ul>
                )}

                {upcoming.length > 0 && (
                    <section>
                        <h2 className="font-display text-xl font-bold">
                            Em preparação
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            Distâncias e dias aproximados.
                        </p>
                        <ul className="mt-3 divide-y rounded-2xl border bg-card">
                            {upcoming.map((caminho) => {
                                const days =
                                    mode === 'foot'
                                        ? caminho.foot
                                        : caminho.bike;

                                return (
                                    <li
                                        key={caminho.name}
                                        className="flex flex-wrap items-center justify-between gap-x-6 gap-y-1 px-5 py-3"
                                    >
                                        <div>
                                            <p className="font-semibold">
                                                {caminho.name}
                                            </p>
                                            <p className="text-sm text-muted-foreground">
                                                Início: {caminho.starts_at}
                                            </p>
                                        </div>
                                        <div className="flex items-center gap-3 text-sm">
                                            <span>
                                                {caminho.km} km
                                                {days && ` · ${days} dias`}
                                            </span>
                                            <Badge variant="outline">
                                                Em breve
                                            </Badge>
                                        </div>
                                    </li>
                                );
                            })}
                        </ul>
                    </section>
                )}
            </div>
        </>
    );
}

CaminhosIndex.layout = {
    breadcrumbs: [{ title: 'Caminhos de Santiago', href: index() }],
};
