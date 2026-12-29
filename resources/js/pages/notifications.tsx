import { Head, Link, router } from '@inertiajs/react';
import {
    BedDouble,
    Bell,
    CloudLightning,
    Flag,
    FlagOff,
    Footprints,
    MessageCircle,
    Rss,
    UserPlus,
    Users,
} from 'lucide-react';
import type { ReactNode } from 'react';
import NotificationController from '@/actions/App/Http/Controllers/NotificationController';
import { SealMark } from '@/components/seal-button';
import { Button } from '@/components/ui/button';
import { formatDate, formatDateTime } from '@/lib/itinerary';
import { cn } from '@/lib/utils';
import { index } from '@/routes/notifications';

type Kind =
    | 'entry'
    | 'comment'
    | 'invite'
    | 'companion'
    | 'joined'
    | 'start'
    | 'end'
    | 'seal'
    | 'booking'
    | 'weather';

type Notice = {
    id: string;
    kind: Kind;
    actor: { id: number; name: string };
    itinerary: { slug: string; name: string } | null;
    /** Só nos carimbos: o que foi carimbado. */
    target?: 'entry' | 'comment' | 'itinerary' | 'track';
    track?: { id: number; name: string } | null;
    title: string | null;
    excerpt: string | null;
    /** Só em `start`: quando começou a rota. */
    started_at?: string;
    /** Só em `end`: quando a terminou. */
    ended_at?: string;
    url: string;
    read: boolean;
    created_at: string | null;
};

type Props = {
    notifications: {
        data: Notice[];
        next_page_url: string | null;
        prev_page_url: string | null;
    };
};

const icons: Record<Kind, ReactNode> = {
    entry: <Rss />,
    comment: <MessageCircle />,
    invite: <UserPlus />,
    companion: <Footprints />,
    joined: <Users />,
    start: <Flag />,
    end: <FlagOff />,
    seal: <SealMark />,
    booking: <BedDouble />,
    weather: <CloudLightning />,
};

function sentence(n: Notice): ReactNode {
    const who = <strong>{n.actor.name}</strong>;
    // Comentários num trilho carregado não têm rota: «o trilho X».
    const route = n.itinerary ? (
        <strong>{n.itinerary.name}</strong>
    ) : (
        <>
            o trilho <strong>{n.track?.name}</strong>
        </>
    );

    switch (n.kind) {
        case 'entry':
            return (
                <>
                    {who} publicou em {route}
                    {n.title && <>: «{n.title}»</>}
                </>
            );
        case 'comment':
            return n.itinerary ? (
                <>
                    {who} comentou {n.title ? <>«{n.title}»</> : 'uma entrada'}{' '}
                    em {route}
                </>
            ) : (
                <>
                    {who} comentou {route}
                </>
            );
        case 'invite':
            return (
                <>
                    {who} convidou-te para acompanhar a rota {route}
                </>
            );
        case 'companion':
            return (
                <>
                    {who} convidou-te para fazer a rota {route}. Quando
                    partires, confirma na página da rota.
                </>
            );
        case 'start':
            return (
                <>
                    {who} começou a rota {route}
                    {n.started_at && <> a {formatDateTime(n.started_at)}</>}
                </>
            );
        case 'end':
            return (
                <>
                    {who} terminou a rota {route}
                    {n.ended_at && <> a {formatDateTime(n.ended_at)}</>}
                </>
            );
        case 'seal':
            switch (n.target) {
                case 'track':
                    return (
                        <>
                            {who} carimbou o teu trilho{' '}
                            <strong>{n.track?.name}</strong>
                        </>
                    );
                case 'itinerary':
                    return (
                        <>
                            {who} carimbou a tua rota {route}
                        </>
                    );
                case 'comment':
                    return (
                        <>
                            {who} carimbou o teu comentário em{' '}
                            {n.title ? <>«{n.title}»</> : route}
                        </>
                    );
                default:
                    return (
                        <>
                            {who} carimbou{' '}
                            {n.title ? <>«{n.title}»</> : 'a tua publicação'} em{' '}
                            {route}
                        </>
                    );
            }
        case 'booking':
            return (
                <>
                    Está na altura de reservar <strong>{n.title}</strong>, na
                    rota {route}
                </>
            );
        case 'weather':
            return (
                <>
                    <strong>{n.title}</strong>, na rota {route}
                </>
            );
        case 'joined':
            return (
                <>
                    {who} entrou na tua rota {route} pelo link de convite
                </>
            );
    }
}

/** Avisos: publicações e comentários nas rotas, convites. */
export default function Notifications({ notifications }: Props) {
    const clear = () => {
        if (confirm('Apagar todos os avisos?')) {
            router.delete(NotificationController.destroyAll.url());
        }
    };

    return (
        <>
            <Head title="Avisos" />

            <div className="mx-auto flex w-full max-w-3xl flex-col gap-4 p-4 md:p-6">
                <div className="flex items-center justify-between gap-2">
                    <h1 className="font-display text-3xl font-bold">Avisos</h1>
                    {notifications.data.length > 0 && (
                        <Button variant="outline" size="sm" onClick={clear}>
                            Apagar todos
                        </Button>
                    )}
                </div>

                {notifications.data.length === 0 ? (
                    <p className="flex flex-col items-center gap-2 rounded-2xl border border-dashed bg-card p-8 text-center text-muted-foreground">
                        <Bell className="size-6" />
                        Sem avisos. Quando alguém publicar, comentar ou carimbar
                        nas tuas rotas, ou te convidar para uma, aparece aqui.
                        Os lembretes para reservar e o mau tempo nas tuas rotas
                        também.
                    </p>
                ) : (
                    <ul className="flex flex-col gap-2">
                        {notifications.data.map((n) => (
                            <li key={n.id}>
                                <Link
                                    href={n.url}
                                    className={cn(
                                        'flex gap-3 rounded-xl border bg-card p-4 transition hover:border-forest',
                                        !n.read &&
                                            'border-caminho bg-caminho/10',
                                    )}
                                >
                                    <span className="flex size-9 shrink-0 items-center justify-center rounded-full bg-caminho/20 text-forest [&_svg]:size-4">
                                        {icons[n.kind]}
                                    </span>
                                    <span className="min-w-0 flex-1">
                                        <span className="block text-sm">
                                            {sentence(n)}
                                        </span>
                                        {n.excerpt && (
                                            <span
                                                className={cn(
                                                    'mt-1 block text-sm text-muted-foreground',
                                                    n.kind !== 'weather' &&
                                                        'truncate',
                                                )}
                                            >
                                                {n.excerpt}
                                            </span>
                                        )}
                                        <span className="mt-1 block text-xs text-muted-foreground">
                                            {formatDate(n.created_at)}
                                        </span>
                                    </span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}

                {(notifications.prev_page_url ||
                    notifications.next_page_url) && (
                    <div className="flex justify-between text-sm font-semibold">
                        {notifications.prev_page_url ? (
                            <Link
                                href={notifications.prev_page_url}
                                className="text-forest hover:underline"
                            >
                                ← Mais recentes
                            </Link>
                        ) : (
                            <span />
                        )}
                        {notifications.next_page_url && (
                            <Link
                                href={notifications.next_page_url}
                                className="text-forest hover:underline"
                            >
                                Mais antigos →
                            </Link>
                        )}
                    </div>
                )}
            </div>
        </>
    );
}

Notifications.layout = {
    breadcrumbs: [{ title: 'Avisos', href: index() }],
};
