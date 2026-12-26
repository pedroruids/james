import { Form, Head } from '@inertiajs/react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { selectClass } from '@/components/itinerary-settings-fields';
import { ModeSwitch } from '@/components/mode-switch';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatDistance } from '@/lib/format';
import { index, show, start, store } from '@/routes/caminhos';
import type { CaminhoSummary, TravelMode } from '@/types';

type Props = {
    caminho: CaminhoSummary;
    mode: TravelMode;
    stages: { day: number; name: string; distance_m: number }[];
};

function compostelaNote(distance: number, minimum: number, whole: boolean) {
    if (distance >= minimum * 1000) {
        return `Passa os ${minimum} km pedidos para a Compostela.`;
    }

    const short = `Fica abaixo dos ${minimum} km pedidos para a Compostela.`;

    return whole ? short : `${short} Para a teres, começa mais atrás.`;
}

export default function CaminhoStart({ caminho, mode, stages }: Props) {
    // As etapas mudam com o modo: um início que não existe volta ao primeiro.
    const [wanted, setDay] = useState(1);
    const day = stages.some((s) => s.day === wanted) ? wanted : 1;
    const current = caminho.modes.find((m) => m.mode === mode);
    const chosen = stages.filter((s) => s.day >= day);
    const distance = chosen.reduce((sum, s) => sum + s.distance_m, 0);
    const minimum = current?.compostela_km;

    return (
        <>
            <Head title={`Fazer: ${caminho.name}`} />

            <div className="flex max-w-xl flex-col gap-6 p-4 md:p-6">
                <header>
                    <p className="text-muted-foreground">{caminho.name}</p>
                    <h1 className="font-display text-3xl leading-tight font-bold">
                        Fazer este Caminho
                    </h1>
                    <p className="mt-1 text-muted-foreground">
                        Criamos uma rota tua, que só tu vês. Depois podes juntar
                        ou dividir etapas e convidar quem vai contigo.
                    </p>
                </header>

                <div className="grid gap-2">
                    <span className="text-sm font-medium">Como vais?</span>
                    <div>
                        <ModeSwitch
                            mode={mode}
                            href={(modo) =>
                                start.url(caminho.slug, { query: { modo } })
                            }
                        />
                    </div>
                </div>

                <Form
                    {...store.form(caminho.slug)}
                    className="flex flex-col gap-6"
                >
                    {({ errors, processing }) => (
                        <>
                            <input
                                type="hidden"
                                name="modo"
                                value={current?.param}
                            />
                            <div className="grid gap-2">
                                <Label htmlFor="inicio">Onde começas?</Label>
                                <select
                                    id="inicio"
                                    name="inicio"
                                    value={day}
                                    onChange={(e) =>
                                        setDay(Number(e.target.value))
                                    }
                                    className={selectClass}
                                >
                                    {stages.map((s) => (
                                        <option key={s.day} value={s.day}>
                                            {s.name.split(' → ')[0]}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={errors.inicio} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="starts_on">
                                    Quando partes? (opcional)
                                </Label>
                                <Input
                                    id="starts_on"
                                    name="starts_on"
                                    type="date"
                                />
                                <InputError message={errors.starts_on} />
                            </div>

                            <div
                                className="rounded-2xl bg-card p-4"
                                aria-live="polite"
                            >
                                <p className="font-display text-xl font-bold">
                                    {chosen.length}{' '}
                                    {chosen.length === 1 ? 'etapa' : 'etapas'} ·{' '}
                                    {formatDistance(distance)}
                                </p>
                                {minimum && (
                                    <p className="text-sm text-muted-foreground">
                                        {compostelaNote(
                                            distance,
                                            minimum,
                                            day === 1,
                                        )}
                                    </p>
                                )}
                            </div>

                            <Button
                                size="lg"
                                disabled={processing}
                                className="self-start"
                            >
                                Criar a minha rota
                            </Button>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

CaminhoStart.layout = (props: Props) => ({
    breadcrumbs: [
        { title: 'Caminhos de Santiago', href: index() },
        { title: props.caminho.name, href: show(props.caminho.slug) },
        { title: 'Fazer', href: start(props.caminho.slug) },
    ],
});
