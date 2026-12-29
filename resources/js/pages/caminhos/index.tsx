import { Head, Link } from '@inertiajs/react';
import { ModeSwitch } from '@/components/mode-switch';
import { Badge } from '@/components/ui/badge';
import { CAMINHOS_TITLE } from '@/lib/caminhos';
import { formatDistance } from '@/lib/format';
import { index, show } from '@/routes/caminhos';
import type {
    CaminhoKind,
    CaminhoSummary,
    TravelMode,
    UpcomingCaminho,
} from '@/types';

type Props = {
    caminhos: CaminhoSummary[];
    upcoming: UpcomingCaminho[];
    mode: TravelMode;
};

const groups: { kind: CaminhoKind; id: string; title: string; text: string }[] =
    [
        {
            kind: 'santiago',
            id: 'santiago',
            title: 'Caminhos de Santiago',
            text: 'Os caminhos dos peregrinos até Santiago de Compostela.',
        },
        {
            kind: 'gr',
            id: 'grandes-rotas',
            title: 'Grandes Rotas',
            text: 'Percursos sinalizados de vários dias, as GR, pelo interior e pela costa de Portugal.',
        },
    ];

export default function CaminhosIndex({ caminhos, upcoming, mode }: Props) {
    const count = (kind: CaminhoKind) =>
        caminhos.filter((c) => c.kind === kind).length;

    return (
        <>
            <Head title={CAMINHOS_TITLE} />

            <div className="flex flex-col gap-8 p-4 md:p-6">
                <header className="flex flex-wrap items-end justify-between gap-4">
                    <div className="max-w-2xl">
                        <h1 className="font-display text-3xl font-bold">
                            Caminhos de Santiago e Grandes Rotas
                        </h1>
                        <p className="mt-1 text-muted-foreground">
                            Etapas prontas a seguir, história e avisos. Escolhe
                            um percurso e fica com uma rota tua, que podes mudar
                            à vontade.
                        </p>
                    </div>
                    <ModeSwitch
                        mode={mode}
                        href={(modo) => index.url({ query: { modo } })}
                    />
                </header>

                {/* A lista é comprida: daqui salta-se para o grupo que se quer. */}
                {groups.every((g) => count(g.kind) > 0) && (
                    <nav aria-label="Grupos" className="flex flex-wrap gap-2">
                        {groups.map((group) => (
                            <a
                                key={group.kind}
                                href={`#${group.id}`}
                                className="rounded-full border bg-card px-4 py-2 text-sm font-semibold hover:border-forest"
                            >
                                {group.title} ({count(group.kind)})
                            </a>
                        ))}
                    </nav>
                )}

                {groups.map((group) => {
                    const items = caminhos.filter((c) => c.kind === group.kind);

                    return (
                        items.length > 0 && (
                            <section
                                key={group.kind}
                                id={group.id}
                                className="scroll-mt-20"
                            >
                                <h2 className="font-display text-2xl font-bold">
                                    {group.title}
                                </h2>
                                <p className="mt-1 max-w-2xl text-muted-foreground">
                                    {group.text}
                                </p>
                                <ul className="mt-4 grid gap-4 lg:grid-cols-2">
                                    {items.map((caminho) => (
                                        <CaminhoCard
                                            key={caminho.slug}
                                            caminho={caminho}
                                            mode={mode}
                                        />
                                    ))}
                                </ul>
                            </section>
                        )
                    );
                })}

                <Upcoming upcoming={upcoming} mode={mode} />
            </div>
        </>
    );
}

CaminhosIndex.layout = {
    breadcrumbs: [{ title: CAMINHOS_TITLE, href: index() }],
};

function CaminhoCard({
    caminho,
    mode,
}: {
    caminho: CaminhoSummary;
    mode: TravelMode;
}) {
    // Há Grandes Rotas só a pé: mostram-se na mesma, com os dias a pé.
    const plan = caminho.modes.find((m) => m.mode === mode) ?? caminho.modes[0];

    return (
        <li>
            <Link
                href={show(caminho.slug)}
                className="flex h-full flex-col gap-4 rounded-2xl border-2 border-forest bg-card p-6 transition hover:border-caminho"
            >
                <div>
                    <p className="text-sm text-muted-foreground">
                        {caminho.starts_at} → {caminho.ends_at}
                    </p>
                    <h3 className="font-display text-2xl leading-tight font-bold">
                        {caminho.name}
                    </h3>
                </div>
                <p>{caminho.summary}</p>
                {plan && (
                    <dl className="mt-auto flex gap-8">
                        <div>
                            <dt className="text-sm text-muted-foreground">
                                Distância
                            </dt>
                            <dd className="font-display text-xl font-bold">
                                {formatDistance(plan.distance_m)}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-sm text-muted-foreground">
                                Dias {plan.label.toLowerCase()}
                            </dt>
                            <dd className="font-display text-xl font-bold">
                                {plan.stages}
                            </dd>
                        </div>
                        {plan.mode !== mode && (
                            <Badge variant="outline" className="self-end">
                                Só {plan.label.toLowerCase()}
                            </Badge>
                        )}
                    </dl>
                )}
            </Link>
        </li>
    );
}

function Upcoming({
    upcoming,
    mode,
}: {
    upcoming: UpcomingCaminho[];
    mode: TravelMode;
}) {
    if (upcoming.length === 0) {
        return null;
    }

    return (
        <section>
            <h2 className="font-display text-xl font-bold">
                Caminhos em preparação
            </h2>
            <p className="text-sm text-muted-foreground">
                Distâncias e dias aproximados.
            </p>
            <ul className="mt-3 divide-y rounded-2xl border bg-card">
                {upcoming.map((caminho) => {
                    const days = mode === 'foot' ? caminho.foot : caminho.bike;

                    return (
                        <li
                            key={caminho.name}
                            className="flex flex-wrap items-center justify-between gap-x-6 gap-y-1 px-5 py-3"
                        >
                            <div>
                                <p className="font-semibold">{caminho.name}</p>
                                <p className="text-sm text-muted-foreground">
                                    Início: {caminho.starts_at}
                                </p>
                            </div>
                            <div className="flex items-center gap-3 text-sm">
                                <span>
                                    {caminho.km} km
                                    {days && ` · ${days} dias`}
                                </span>
                                <Badge variant="outline">Em breve</Badge>
                            </div>
                        </li>
                    );
                })}
            </ul>
        </section>
    );
}
