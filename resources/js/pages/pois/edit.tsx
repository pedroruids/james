import { Head, Link, useForm } from '@inertiajs/react';
import PoiController from '@/actions/App/Http/Controllers/PoiController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { PoiDetail } from '@/types';

type Props = { poi: PoiDetail };

export default function PoiEdit({ poi }: Props) {
    const form = useForm({
        name: poi.name,
        description: poi.description ?? '',
        address: poi.address ?? '',
        website: poi.website ?? '',
        phone: poi.phone ?? '',
        opening_hours: poi.opening_hours ?? '',
        stamps: poi.stamps,
    });

    const field = (
        key: 'name' | 'address' | 'website' | 'phone',
        label: string,
        props: React.InputHTMLAttributes<HTMLInputElement> = {},
    ) => (
        <div className="space-y-1.5">
            <Label htmlFor={key}>{label}</Label>
            <Input
                id={key}
                value={form.data[key]}
                onChange={(e) => form.setData(key, e.target.value)}
                {...props}
            />
            <InputError message={form.errors[key]} />
        </div>
    );

    return (
        <>
            <Head title={`Editar ${poi.name}`} />

            <form
                className="mx-auto max-w-2xl space-y-4 p-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.patch(PoiController.update.url(poi.id));
                }}
            >
                <header>
                    <p className="text-xs font-bold tracking-wide text-muted-foreground uppercase">
                        {poi.category.name}
                    </p>
                    <h1 className="font-display text-3xl font-bold">
                        Editar ficha
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        O que mudares aqui aparece logo na ficha pública.
                    </p>
                </header>

                {field('name', 'Nome', { required: true })}

                <div className="space-y-1.5">
                    <Label htmlFor="description">Descrição</Label>
                    <textarea
                        id="description"
                        rows={5}
                        className="w-full rounded-md border bg-transparent px-3 py-2 text-sm"
                        placeholder="O que um peregrino ou ciclista deve saber: camas, preços, serviços..."
                        value={form.data.description}
                        onChange={(e) =>
                            form.setData('description', e.target.value)
                        }
                    />
                    <InputError message={form.errors.description} />
                </div>

                <div className="space-y-1.5">
                    <Label htmlFor="opening_hours">Horário</Label>
                    <textarea
                        id="opening_hours"
                        rows={3}
                        className="w-full rounded-md border bg-transparent px-3 py-2 text-sm"
                        placeholder={
                            'Por exemplo:\nAbre às 14h, de março a outubro\nFecha às 22h'
                        }
                        value={form.data.opening_hours}
                        onChange={(e) =>
                            form.setData('opening_hours', e.target.value)
                        }
                    />
                    <InputError message={form.errors.opening_hours} />
                </div>

                <div className="flex items-center gap-2">
                    <Checkbox
                        id="stamps"
                        checked={form.data.stamps}
                        onCheckedChange={(checked) =>
                            form.setData('stamps', checked === true)
                        }
                    />
                    <Label htmlFor="stamps">
                        Carimbamos a credencial do peregrino
                    </Label>
                </div>

                {field('address', 'Morada')}
                <div className="grid gap-4 sm:grid-cols-2">
                    {field('phone', 'Telefone', { type: 'tel' })}
                    {field('website', 'Site', {
                        type: 'url',
                        placeholder: 'https://',
                    })}
                </div>

                <div className="flex gap-2">
                    <Button type="submit" disabled={form.processing}>
                        Guardar
                    </Button>
                    <Button asChild variant="ghost">
                        <Link href={PoiController.show.url(poi.id)}>
                            Cancelar
                        </Link>
                    </Button>
                </div>
            </form>
        </>
    );
}
