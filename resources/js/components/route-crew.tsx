import { router } from '@inertiajs/react';
import { Check, Flag, FlagOff } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import ItineraryEndController from '@/actions/App/Http/Controllers/ItineraryEndController';
import ItineraryEntryController from '@/actions/App/Http/Controllers/ItineraryEntryController';
import ItineraryStartController from '@/actions/App/Http/Controllers/ItineraryStartController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatDateTime, toLocalInput } from '@/lib/itinerary';
import type { RouteAction } from '@/lib/route-tabs';
import type { CrewMember } from '@/types';

type Props = {
    slug: string;
    crew: CrewMember[];
    userId: number;
    /** O dono e os companheiros dizem quando começaram e terminaram; quem acompanha só vê. */
    canStart: boolean;
    /** Abre já o formulário, para quem carregou em "Começar" ou "Terminar a rota". */
    action?: RouteAction | null;
};

/** Quem faz a rota, quando cada um começou e terminou, e os botões para o dizer. */
export function RouteCrew({
    slug,
    crew,
    userId,
    canStart,
    action = null,
}: Props) {
    const me = crew.find((m) => m.user.id === userId);
    const [editing, setEditing] = useState<RouteAction | null>(() => {
        // Começar só se ainda não começou, terminar só se já começou.
        const fits =
            action === 'start'
                ? me?.started_at === null
                : me?.started_at != null && me.ended_at === null;

        return fits ? action : null;
    });
    const owner = crew.find((m) => m.owner);
    const others = crew.filter(
        (m) => m.user.id !== userId && m.started_at !== null,
    );

    const undo = (entryId: number, question: string) => {
        if (confirm(question)) {
            router.delete(ItineraryEntryController.destroy.url(entryId), {
                preserveScroll: true,
            });
        }
    };

    return (
        <section
            aria-labelledby="quem-vai"
            className="flex flex-col gap-3 rounded-2xl bg-card p-4"
        >
            <h2
                id="quem-vai"
                className="font-display text-xl leading-tight font-bold"
            >
                Quem faz a rota
            </h2>

            <ul className="flex flex-col gap-2">
                {crew.map((member) => (
                    <li
                        key={member.user.id}
                        className="flex items-center gap-3"
                    >
                        <span className="flex size-9 shrink-0 items-center justify-center rounded-full bg-caminho/20 text-sm font-bold text-forest">
                            {member.user.name.charAt(0).toUpperCase()}
                        </span>
                        <span className="min-w-0 flex-1">
                            <span className="block truncate text-sm font-semibold">
                                {member.user.name}
                                {member.user.id === userId && ' (tu)'}
                            </span>
                            <span className="block text-xs text-muted-foreground">
                                {member.started_at
                                    ? `Começou a ${formatDateTime(member.started_at)}`
                                    : 'Ainda não começou'}
                            </span>
                            {member.ended_at && (
                                <span className="block text-xs text-muted-foreground">
                                    Terminou a {formatDateTime(member.ended_at)}
                                </span>
                            )}
                        </span>
                        {member.started_at && (
                            <Check
                                className="size-4 shrink-0 text-forest"
                                aria-hidden
                            />
                        )}
                    </li>
                ))}
            </ul>

            {canStart && me && !editing && (
                <div className="flex flex-col gap-2 border-t pt-3">
                    {me.started_at === null ? (
                        <>
                            {!me.owner && (
                                <p className="text-sm">
                                    {owner?.started_at
                                        ? `${owner.user.name} já começou. Confirma quando também tiveres começado.`
                                        : `${owner?.user.name} convidou-te para fazer esta rota. Quando partires, confirma aqui.`}
                                </p>
                            )}
                            <Button
                                type="button"
                                className="self-start"
                                onClick={() => setEditing('start')}
                            >
                                <Flag /> Comecei a rota
                            </Button>
                        </>
                    ) : me.ended_at === null ? (
                        <>
                            {!me.owner && owner?.ended_at && (
                                <p className="text-sm">
                                    {owner.user.name} já terminou. A tua rota
                                    continua até a terminares.
                                </p>
                            )}
                            <Button
                                type="button"
                                variant="outline"
                                className="self-start"
                                onClick={() => setEditing('end')}
                            >
                                <FlagOff /> Terminar a rota
                            </Button>
                            <div className="flex gap-4 text-xs text-muted-foreground">
                                <button
                                    type="button"
                                    onClick={() => setEditing('start')}
                                    className="min-h-8 underline"
                                >
                                    Mudar a hora da partida
                                </button>
                                <button
                                    type="button"
                                    onClick={() =>
                                        undo(
                                            me.entry_id!,
                                            'Anular o início? Sai do feed, com os comentários que tiver.',
                                        )
                                    }
                                    className="min-h-8 underline"
                                >
                                    Afinal não comecei
                                </button>
                            </div>
                        </>
                    ) : (
                        <>
                            <p className="text-sm">
                                Terminaste esta rota. O que fizeste e o que
                                publicaste continuam aqui.
                            </p>
                            <div className="flex gap-4 text-xs text-muted-foreground">
                                <button
                                    type="button"
                                    onClick={() => setEditing('end')}
                                    className="min-h-8 underline"
                                >
                                    Mudar a hora ou o motivo
                                </button>
                                <button
                                    type="button"
                                    onClick={() =>
                                        undo(
                                            me.end_id!,
                                            'Continuar a rota? O fim sai do feed, com os comentários que tiver.',
                                        )
                                    }
                                    className="min-h-8 underline"
                                >
                                    Afinal continuo
                                </button>
                            </div>
                        </>
                    )}
                </div>
            )}

            {canStart && me && editing === 'start' && (
                <StartForm
                    slug={slug}
                    startedAt={me.started_at}
                    others={others}
                    onClose={() => setEditing(null)}
                />
            )}

            {canStart && me && editing === 'end' && (
                <EndForm slug={slug} me={me} onClose={() => setEditing(null)} />
            )}
        </section>
    );
}

function StartForm({
    slug,
    startedAt,
    others,
    onClose,
}: {
    slug: string;
    startedAt: string | null;
    others: CrewMember[];
    onClose: () => void;
}) {
    const [value, setValue] = useState(() =>
        toLocalInput(startedAt ? new Date(startedAt) : new Date()),
    );
    const [error, setError] = useState<string>();
    const [saving, setSaving] = useState(false);

    const save = (e: FormEvent) => {
        e.preventDefault();
        router.post(
            ItineraryStartController.store.url(slug),
            // A hora do browser vai com o fuso, para ser a mesma em todo o lado.
            { started_at: new Date(value).toISOString() },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onError: (errors) => setError(errors.started_at),
                onSuccess: onClose,
            },
        );
    };

    return (
        <form
            onSubmit={save}
            className="flex flex-col items-start gap-2 border-t pt-3"
        >
            <Label htmlFor="started_at">Quando começaste?</Label>
            <Input
                id="started_at"
                type="datetime-local"
                required
                value={value}
                onChange={(e) => setValue(e.target.value)}
                className="w-auto"
            />
            <InputError message={error} />
            {others.map((other) => (
                <button
                    key={other.user.id}
                    type="button"
                    onClick={() =>
                        setValue(toLocalInput(new Date(other.started_at!)))
                    }
                    className="min-h-8 text-left text-sm text-forest underline"
                >
                    À mesma hora que {other.user.name} (
                    {formatDateTime(other.started_at!)})
                </button>
            ))}
            {startedAt === null && (
                <p className="text-xs text-muted-foreground">
                    Aparece no feed e nos avisos do dono e dos convidados. Mais
                    ninguém vê.
                </p>
            )}
            <div className="flex gap-2">
                <Button type="submit" disabled={saving}>
                    {startedAt === null ? 'Confirmar' : 'Guardar'}
                </Button>
                <Button type="button" variant="ghost" onClick={onClose}>
                    Cancelar
                </Button>
            </div>
        </form>
    );
}

function EndForm({
    slug,
    me,
    onClose,
}: {
    slug: string;
    me: CrewMember;
    onClose: () => void;
}) {
    const [value, setValue] = useState(() =>
        toLocalInput(me.ended_at ? new Date(me.ended_at) : new Date()),
    );
    const [reason, setReason] = useState(me.end_reason ?? '');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [saving, setSaving] = useState(false);

    const save = (e: FormEvent) => {
        e.preventDefault();
        router.post(
            ItineraryEndController.store.url(slug),
            { ended_at: new Date(value).toISOString(), reason },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onError: setErrors,
                onSuccess: onClose,
            },
        );
    };

    return (
        <form
            onSubmit={save}
            className="flex flex-col items-start gap-2 border-t pt-3"
        >
            {me.ended_at === null && (
                <p className="text-sm">
                    Podes terminar em qualquer dia, mesmo com etapas por fazer.
                    Não se apaga nada: ficam os dias feitos, os trilhos e o
                    feed.
                </p>
            )}
            <Label htmlFor="ended_at">Quando terminaste?</Label>
            <Input
                id="ended_at"
                type="datetime-local"
                required
                value={value}
                onChange={(e) => setValue(e.target.value)}
                className="w-auto"
            />
            <InputError message={errors.ended_at} />
            <Label htmlFor="reason">Queres dizer porquê? (opcional)</Label>
            <textarea
                id="reason"
                rows={2}
                maxLength={1000}
                value={reason}
                onChange={(e) => setReason(e.target.value)}
                placeholder="Ex.: o joelho não deixou, volto na primavera"
                className="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm"
            />
            <InputError message={errors.reason} />
            {me.ended_at === null && (
                <p className="text-xs text-muted-foreground">
                    Aparece no feed e nos avisos do dono e dos convidados. Mais
                    ninguém vê. Se mudares de ideias, podes continuar a rota.
                </p>
            )}
            <div className="flex gap-2">
                <Button type="submit" disabled={saving}>
                    {me.ended_at === null ? 'Terminar a rota' : 'Guardar'}
                </Button>
                <Button type="button" variant="ghost" onClick={onClose}>
                    Cancelar
                </Button>
            </div>
        </form>
    );
}
