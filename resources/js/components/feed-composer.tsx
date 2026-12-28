import { Form } from '@inertiajs/react';
import { MapPin } from 'lucide-react';
import { useState } from 'react';
import ItineraryEntryController from '@/actions/App/Http/Controllers/ItineraryEntryController';
import InputError from '@/components/input-error';
import { selectClass } from '@/components/itinerary-settings-fields';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { entryStyles } from '@/lib/itinerary';
import type {
    EntryType,
    Itinerary,
    ItineraryLeg,
    PoiCategoryOption,
} from '@/types';

type Point = { lat: number; lon: number };

/**
 * Escrever no feed da rota (nota, POI ou foto), no track selecionado e,
 * opcionalmente, no ponto marcado no mapa. Usado pelo dono e pelos convidados editores.
 */
export function FeedComposer({
    itinerary,
    leg,
    poiCategories,
    point,
    onClearPoint,
    allowPoi = true,
}: {
    /** Sem mapa (página do feed) não se marca POIs. */
    allowPoi?: boolean;
    itinerary: Pick<Itinerary, 'slug'>;
    leg: ItineraryLeg | null;
    poiCategories: PoiCategoryOption[];
    point: Point | null;
    onClearPoint: () => void;
}) {
    const [type, setType] = useState<EntryType>('note');

    return (
        <Form
            {...ItineraryEntryController.store.form(itinerary.slug)}
            options={{ preserveScroll: true, preserveState: true }}
            resetOnSuccess
            onSuccess={onClearPoint}
            className="flex flex-col gap-2 rounded-2xl border p-3"
        >
            {({ processing, errors }) => (
                <>
                    <input type="hidden" name="type" value={type} />
                    {leg && (
                        <input
                            type="hidden"
                            name="itinerary_track_id"
                            value={leg.id}
                        />
                    )}
                    {point && (
                        <>
                            <input type="hidden" name="lat" value={point.lat} />
                            <input type="hidden" name="lon" value={point.lon} />
                        </>
                    )}

                    <div
                        className="flex gap-1.5"
                        role="radiogroup"
                        aria-label="Tipo de entrada"
                    >
                        {(['note', 'poi', 'photo'] as EntryType[])
                            .filter((key) => allowPoi || key !== 'poi')
                            .map((key) => (
                                <button
                                    key={key}
                                    type="button"
                                    role="radio"
                                    aria-checked={type === key}
                                    onClick={() => setType(key)}
                                    className="min-h-8 rounded-lg px-2.5 text-sm font-semibold"
                                    style={
                                        type === key
                                            ? {
                                                  color: entryStyles[key].fg,
                                                  background:
                                                      entryStyles[key].bg,
                                              }
                                            : undefined
                                    }
                                >
                                    {entryStyles[key].label}
                                </button>
                            ))}
                    </div>

                    <Input
                        name="title"
                        required
                        placeholder={
                            type === 'poi'
                                ? 'Nome do sítio'
                                : type === 'photo'
                                  ? 'Legenda da foto'
                                  : 'Título da nota'
                        }
                        aria-label="Título"
                    />
                    <InputError message={errors.title} />

                    <textarea
                        name="body"
                        rows={2}
                        placeholder="Detalhes (opcional)"
                        aria-label="Detalhes"
                        className="rounded-md border border-input bg-card px-3 py-2 text-sm"
                    />

                    {type === 'poi' && (
                        <>
                            <select
                                name="poi_category_id"
                                required
                                defaultValue=""
                                className={selectClass}
                                aria-label="Categoria do sítio"
                            >
                                <option value="" disabled>
                                    Categoria…
                                </option>
                                {poiCategories.map((c) => (
                                    <option key={c.id} value={c.id}>
                                        {c.name}
                                    </option>
                                ))}
                            </select>
                            <InputError message={errors.poi_category_id} />
                        </>
                    )}

                    {type === 'photo' && (
                        <>
                            <Input
                                name="photo"
                                type="file"
                                accept="image/*"
                                required
                                aria-label="Foto"
                            />
                            <InputError message={errors.photo} />
                        </>
                    )}

                    {allowPoi && (
                        <div className="flex items-center gap-2 text-xs text-muted-foreground">
                            <MapPin className="size-3.5" />
                            {point ? (
                                <>
                                    <span>
                                        {point.lat.toFixed(5)},{' '}
                                        {point.lon.toFixed(5)}
                                    </span>
                                    <button
                                        type="button"
                                        onClick={onClearPoint}
                                        className="underline"
                                    >
                                        limpar
                                    </button>
                                </>
                            ) : (
                                <span>
                                    {type === 'poi'
                                        ? 'Clica no mapa para marcar o sítio.'
                                        : 'Sem local (clica no mapa para marcar).'}
                                </span>
                            )}
                        </div>
                    )}
                    <InputError message={errors.lat} />

                    <Button
                        size="sm"
                        disabled={processing}
                        className="self-end"
                    >
                        {processing && <Spinner />}
                        Publicar{leg ? ` em ${leg.label}` : ''}
                    </Button>
                </>
            )}
        </Form>
    );
}
