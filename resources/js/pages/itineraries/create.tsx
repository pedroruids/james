import { Form, Head } from '@inertiajs/react';
import ItineraryController from '@/actions/App/Http/Controllers/ItineraryController';
import Heading from '@/components/heading';
import { ItinerarySettingsFields } from '@/components/itinerary-settings-fields';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { create, index } from '@/routes/itineraries';
import type { SelectOption } from '@/types';

export default function ItineraryCreate({
    activityTypes,
}: {
    activityTypes: SelectOption[];
}) {
    return (
        <>
            <Head title="Planear rota" />

            <div className="max-w-xl space-y-6 p-4 md:p-6">
                <Heading
                    title="Planear rota"
                    description="Dá um nome à rota. A seguir juntas os tracks: um por dia, mais as variantes opcionais."
                />

                <Form
                    {...ItineraryController.store.form()}
                    className="space-y-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <ItinerarySettingsFields
                                activityTypes={activityTypes}
                                errors={errors}
                            />
                            <Button disabled={processing}>
                                {processing && <Spinner />}
                                Continuar para o planeador
                            </Button>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

ItineraryCreate.layout = {
    breadcrumbs: [
        { title: 'Rotas', href: index() },
        { title: 'Planear', href: create() },
    ],
};
