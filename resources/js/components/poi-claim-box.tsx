import { useForm, usePage } from '@inertiajs/react';
import { Store } from 'lucide-react';
import { useState } from 'react';
import PoiController from '@/actions/App/Http/Controllers/PoiController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { login } from '@/routes';
import type { PoiClaimStatus } from '@/types';

type Props = {
    poiId: number;
    canClaim: boolean;
    claim: PoiClaimStatus | null;
};

/**
 * "És o dono?": pedido para gerir a ficha (horário, contactos, descrição),
 * aprovado por quem modera.
 */
export function PoiClaimBox({ poiId, canClaim, claim }: Props) {
    const { auth } = usePage().props;
    const [open, setOpen] = useState(false);
    const form = useForm({ message: '' });

    if (claim?.status === 'pending') {
        return (
            <div className="rounded-xl border border-dashed p-4 text-sm">
                <p className="font-semibold">Pedido enviado</p>
                <p className="text-muted-foreground">
                    Vamos confirmar que és o dono e depois podes editar esta
                    ficha.
                </p>
            </div>
        );
    }

    return (
        <div className="space-y-2 rounded-xl border p-4 text-sm">
            <p className="flex items-center gap-2 font-semibold">
                <Store className="size-4" /> És o dono deste sítio?
            </p>
            <p className="text-muted-foreground">
                Pede para gerir a ficha e mantém o horário, os contactos e a
                descrição em dia.
            </p>

            {claim?.status === 'rejected' && (
                <p className="text-red-700">
                    O teu último pedido não foi aceite
                    {claim.review_note ? `: ${claim.review_note}` : '.'}
                </p>
            )}

            {!auth.user ? (
                <a href={login().url} className="font-semibold text-forest">
                    Entra para pedir
                </a>
            ) : !canClaim ? null : !open ? (
                <Button
                    variant="outline"
                    className="w-full"
                    onClick={() => setOpen(true)}
                >
                    Pedir para gerir esta ficha
                </Button>
            ) : (
                <form
                    className="space-y-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post(PoiController.claim.url(poiId), {
                            preserveScroll: true,
                        });
                    }}
                >
                    <label htmlFor="claim-message" className="sr-only">
                        Mensagem
                    </label>
                    <textarea
                        id="claim-message"
                        rows={4}
                        className="w-full rounded-md border bg-transparent px-3 py-2"
                        placeholder="Por exemplo: sou a responsável pelo albergue desde 2019. Podem ligar-me para o número da ficha."
                        value={form.data.message}
                        onChange={(e) =>
                            form.setData('message', e.target.value)
                        }
                    />
                    <InputError message={form.errors.message} />
                    <Button
                        type="submit"
                        className="w-full"
                        disabled={form.processing}
                    >
                        Enviar pedido
                    </Button>
                </form>
            )}
        </div>
    );
}
