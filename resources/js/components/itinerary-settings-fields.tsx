import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { SelectOption } from '@/types';

export const selectClass =
    'h-9 w-full rounded-md border border-input bg-card px-3 text-sm';

type Props = {
    activityTypes: SelectOption[];
    errors: Record<string, string>;
    defaults?: {
        name?: string;
        description?: string | null;
        activity_type?: string;
        visibility?: string;
    };
};

/**
 * Campos de uma rota (nome, atividade, visibilidade, descrição), para criar e editar.
 */
export function ItinerarySettingsFields({
    activityTypes,
    errors,
    defaults = {},
}: Props) {
    return (
        <>
            <div className="grid gap-2">
                <Label htmlFor="name">Nome</Label>
                <Input
                    id="name"
                    name="name"
                    required
                    defaultValue={defaults.name}
                    placeholder="Ex.: Caminho Português Central"
                />
                <InputError message={errors.name} />
            </div>

            <div className="grid gap-4 sm:grid-cols-2">
                <div className="grid gap-2">
                    <Label htmlFor="activity_type">Atividade</Label>
                    <select
                        id="activity_type"
                        name="activity_type"
                        defaultValue={defaults.activity_type ?? 'pilgrimage'}
                        className={selectClass}
                    >
                        {activityTypes.map((type) => (
                            <option key={type.value} value={type.value}>
                                {type.label}
                            </option>
                        ))}
                    </select>
                    <InputError message={errors.activity_type} />
                </div>
                <div className="grid gap-2">
                    <Label htmlFor="visibility">Visibilidade</Label>
                    <select
                        id="visibility"
                        name="visibility"
                        defaultValue={defaults.visibility ?? 'public'}
                        className={selectClass}
                    >
                        <option value="public">Pública</option>
                        <option value="private">Só eu</option>
                    </select>
                    <InputError message={errors.visibility} />
                </div>
            </div>

            <div className="grid gap-2">
                <Label htmlFor="description">Descrição</Label>
                <textarea
                    id="description"
                    name="description"
                    rows={3}
                    defaultValue={defaults.description ?? ''}
                    className="rounded-md border border-input bg-card px-3 py-2 text-sm"
                />
                <InputError message={errors.description} />
            </div>
        </>
    );
}
