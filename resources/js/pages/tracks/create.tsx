import { Form, Head, Link } from '@inertiajs/react';
import TrackController from '@/actions/App/Http/Controllers/TrackController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { create as createMenu } from '@/routes';
import { create, strava } from '@/routes/tracks';
import type { SelectOption } from '@/types';

type Props = {
    activityTypes: SelectOption[];
    maxUploadKb: number;
};

const selectClass = 'h-9 w-full rounded-md border bg-transparent px-3 text-sm';

export default function TrackCreate({ activityTypes, maxUploadKb }: Props) {
    return (
        <>
            <Head title="Carregar trilho" />

            <div className="max-w-xl space-y-6 p-4">
                <Heading
                    title="Carregar trilho"
                    description={`GPX, FIT ou TCX (Garmin, Wahoo, Karoo...), até ${Math.round(maxUploadKb / 1024)} MB.`}
                />

                <p className="text-sm text-muted-foreground">
                    Tens os trilhos no Strava?{' '}
                    <Link
                        href={strava()}
                        className="font-medium text-forest hover:underline"
                    >
                        Importa o arquivo da tua conta
                    </Link>{' '}
                    de uma só vez.
                </p>

                <Form {...TrackController.store.form()} className="space-y-6">
                    {({ processing, errors, progress }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="file">Ficheiro</Label>
                                <Input
                                    id="file"
                                    name="file"
                                    type="file"
                                    accept=".gpx,.fit,.tcx"
                                    required
                                />
                                {progress && (
                                    <progress
                                        value={progress.percentage}
                                        max="100"
                                        className="w-full"
                                    />
                                )}
                                <InputError message={errors.file} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="name">Nome</Label>
                                <Input
                                    id="name"
                                    name="name"
                                    placeholder="Se vazio, usamos o nome que vem no ficheiro"
                                />
                                <InputError message={errors.name} />
                            </div>

                            <div className="grid gap-2 sm:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label htmlFor="activity_type">
                                        Atividade
                                    </Label>
                                    <select
                                        id="activity_type"
                                        name="activity_type"
                                        defaultValue="hiking"
                                        className={selectClass}
                                    >
                                        {activityTypes.map((type) => (
                                            <option
                                                key={type.value}
                                                value={type.value}
                                            >
                                                {type.label}
                                            </option>
                                        ))}
                                    </select>
                                    <InputError
                                        message={errors.activity_type}
                                    />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="visibility">
                                        Visibilidade
                                    </Label>
                                    <select
                                        id="visibility"
                                        name="visibility"
                                        defaultValue="private"
                                        className={selectClass}
                                    >
                                        <option value="public">Público</option>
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
                                    rows={4}
                                    className="rounded-md border bg-transparent px-3 py-2 text-sm"
                                />
                                <InputError message={errors.description} />
                            </div>

                            <label className="flex items-start gap-3 rounded-xl border p-4 text-sm">
                                <input
                                    type="checkbox"
                                    name="split"
                                    value="1"
                                    className="mt-0.5 size-4 accent-forest"
                                />
                                <span className="grid gap-1">
                                    <span className="font-medium">
                                        É um trilho grande: dividir em etapas
                                    </span>
                                    <span className="text-muted-foreground">
                                        A seguir escolhes se vais a pé ou de
                                        bicicleta e em quantos dias, e o trilho
                                        passa a ser uma rota de vários dias. O
                                        trilho completo também fica guardado.
                                    </span>
                                </span>
                            </label>

                            <Button disabled={processing}>
                                {processing && <Spinner />}
                                Carregar
                            </Button>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

TrackCreate.layout = {
    breadcrumbs: [
        { title: 'Criar', href: createMenu() },
        { title: 'Carregar', href: create() },
    ],
};
