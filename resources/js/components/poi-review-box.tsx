import { useForm } from '@inertiajs/react';
import { Check, X } from 'lucide-react';
import PoiModerationController from '@/actions/App/Http/Controllers/Admin/PoiModerationController';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';
import type { PoiDetail } from '@/types';

/** Aprovar ou rejeitar (com nota opcional para quem propôs). */
export function ReviewBox({
    poi,
    compact = false,
}: {
    poi: Pick<PoiDetail, 'id'>;
    compact?: boolean;
}) {
    const form = useForm({ status: '', note: '' });
    const send = (status: 'approved' | 'rejected') => {
        form.transform((data) => ({ ...data, status }));
        form.patch(PoiModerationController.update.url(poi.id), {
            preserveScroll: true,
        });
    };

    return (
        <div
            className={cn(
                'space-y-2',
                !compact && 'rounded-xl border-2 border-caminho p-4',
            )}
        >
            {!compact && <p className="text-sm font-bold">Moderação</p>}
            <Input
                value={form.data.note}
                onChange={(e) => form.setData('note', e.target.value)}
                placeholder="Nota para quem propôs (opcional)"
                aria-label="Nota"
            />
            <div className="flex gap-2">
                <Button
                    size="sm"
                    className="flex-1"
                    disabled={form.processing}
                    onClick={() => send('approved')}
                >
                    <Check /> Aprovar
                </Button>
                <Button
                    size="sm"
                    variant="outline"
                    className="flex-1"
                    disabled={form.processing}
                    onClick={() => send('rejected')}
                >
                    <X /> Rejeitar
                </Button>
            </div>
        </div>
    );
}
