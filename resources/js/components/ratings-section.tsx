import { router, useForm, usePage } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { Stars, StarInput } from '@/components/star-rating';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { formatDate } from '@/lib/itinerary';
import { login } from '@/routes';
import type { RatingSummary } from '@/types';

type Props = {
    ratings: RatingSummary;
    canRate: boolean;
    storeUrl: string;
    destroyUrl: string;
    /** Porque não se pode avaliar (ex.: é o teu próprio POI). */
    cannotRateReason?: string;
};

/**
 * Média, as últimas avaliações e o formulário para avaliar (1 a 5 estrelas).
 */
export function RatingsSection({
    ratings,
    canRate,
    storeUrl,
    destroyUrl,
    cannotRateReason,
}: Props) {
    const { auth } = usePage().props;
    const form = useForm({
        stars: ratings.mine?.stars ?? 0,
        comment: ratings.mine?.comment ?? '',
    });

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        form.post(storeUrl, { preserveScroll: true });
    };

    return (
        <section className="space-y-4 rounded-xl border bg-card p-4">
            <div className="flex items-center justify-between gap-4">
                <h2 className="font-display text-lg font-bold">Avaliações</h2>
                {ratings.average !== null ? (
                    <div className="flex items-center gap-2">
                        <Stars value={ratings.average} />
                        <span className="font-display text-lg font-bold">
                            {ratings.average.toLocaleString('pt-PT')}
                        </span>
                        <span className="text-sm text-muted-foreground">
                            ({ratings.count})
                        </span>
                    </div>
                ) : (
                    <span className="text-sm text-muted-foreground">
                        Ainda sem avaliações
                    </span>
                )}
            </div>

            {canRate ? (
                <form
                    onSubmit={submit}
                    className="space-y-2 rounded-lg bg-muted p-3"
                >
                    <p className="text-sm font-semibold">
                        {ratings.mine ? 'A tua avaliação' : 'Avalia'}
                    </p>
                    <StarInput
                        value={form.data.stars}
                        onChange={(stars) => form.setData('stars', stars)}
                    />
                    <InputError message={form.errors.stars} />
                    <textarea
                        value={form.data.comment}
                        onChange={(e) =>
                            form.setData('comment', e.target.value)
                        }
                        placeholder="Comentário (opcional)"
                        rows={2}
                        className="w-full rounded-md border bg-background px-3 py-2 text-sm"
                    />
                    <InputError message={form.errors.comment} />
                    <div className="flex gap-2">
                        <Button
                            size="sm"
                            disabled={form.processing || form.data.stars === 0}
                        >
                            {form.processing && <Spinner />}
                            {ratings.mine ? 'Atualizar' : 'Publicar'}
                        </Button>
                        {ratings.mine && (
                            <Button
                                type="button"
                                size="sm"
                                variant="ghost"
                                onClick={() =>
                                    router.delete(destroyUrl, {
                                        preserveScroll: true,
                                        onSuccess: () =>
                                            form.setData({
                                                stars: 0,
                                                comment: '',
                                            }),
                                    })
                                }
                            >
                                Apagar a minha
                            </Button>
                        )}
                    </div>
                </form>
            ) : !auth.user ? (
                <p className="text-sm text-muted-foreground">
                    <a href={login().url} className="font-semibold text-forest">
                        Entra
                    </a>{' '}
                    para avaliar.
                </p>
            ) : (
                cannotRateReason && (
                    <p className="text-sm text-muted-foreground">
                        {cannotRateReason}
                    </p>
                )
            )}

            {ratings.recent.length > 0 && (
                <ul className="divide-y">
                    {ratings.recent.map((r) => (
                        <li key={r.id} className="space-y-1 py-2 text-sm">
                            <div className="flex items-center justify-between gap-2">
                                <span className="flex items-center gap-2">
                                    <Stars value={r.stars} />
                                    <span className="font-semibold">
                                        {r.user}
                                    </span>
                                </span>
                                <span className="text-xs text-muted-foreground">
                                    {formatDate(r.created_at)}
                                </span>
                            </div>
                            {r.comment && (
                                <p className="text-muted-foreground">
                                    {r.comment}
                                </p>
                            )}
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}
