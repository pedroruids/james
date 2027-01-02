import { usePage } from '@inertiajs/react';
import { useId } from 'react';
import InputError from '@/components/input-error';
import { selectClass } from '@/components/itinerary-settings-fields';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    assistLevels,
    defaultEbike,
    isComplete,
    MAX_BATTERY_WH,
    MIN_BATTERY_WH,
} from '@/lib/ebike';
import type { Ebike, EbikeAssist } from '@/types';

/**
 * "Vou de bicicleta elétrica": a bateria e a ajuda do motor, para avisar dos
 * dias em que uma carga não chega.
 */
export function EbikeFields({
    value,
    last,
    onChange,
}: {
    value: Ebike | null;
    /** A última que a pessoa indicou. */
    last: Ebike | null;
    onChange: (ebike: Ebike | null) => void;
}) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const id = useId();

    return (
        <div className="grid gap-3">
            <label className="flex min-h-10 w-fit cursor-pointer items-center gap-2 text-sm font-medium">
                <input
                    type="checkbox"
                    checked={value !== null}
                    onChange={(e) =>
                        onChange(
                            e.target.checked ? (last ?? defaultEbike) : null,
                        )
                    }
                    className="size-4 accent-forest"
                />
                Vou de bicicleta elétrica
            </label>

            {value && (
                <>
                    <div className="flex flex-wrap gap-4">
                        <div className="grid gap-1">
                            <Label htmlFor={`${id}-battery`}>
                                Bateria (Wh)
                            </Label>
                            <Input
                                id={`${id}-battery`}
                                type="number"
                                inputMode="numeric"
                                min={MIN_BATTERY_WH}
                                max={MAX_BATTERY_WH}
                                className="w-32 bg-card"
                                value={value.battery_wh || ''}
                                onChange={(e) =>
                                    onChange({
                                        ...value,
                                        battery_wh: Math.round(
                                            Number(e.target.value),
                                        ),
                                    })
                                }
                            />
                        </div>
                        <div className="grid gap-1">
                            <Label htmlFor={`${id}-assist`}>
                                Ajuda do motor
                            </Label>
                            <select
                                id={`${id}-assist`}
                                className={selectClass}
                                value={value.assist}
                                onChange={(e) =>
                                    onChange({
                                        ...value,
                                        assist: e.target.value as EbikeAssist,
                                    })
                                }
                            >
                                {assistLevels.map((level) => (
                                    <option
                                        key={level.value}
                                        value={level.value}
                                    >
                                        {level.label}
                                    </option>
                                ))}
                            </select>
                        </div>
                    </div>
                    <InputError
                        message={
                            isComplete(value)
                                ? (errors['ebike.battery_wh'] ??
                                  errors['ebike.assist'])
                                : `Escreve a capacidade, entre ${MIN_BATTERY_WH} e ${MAX_BATTERY_WH} Wh.`
                        }
                    />
                    <p className="text-xs text-muted-foreground">
                        A capacidade vem escrita na bateria. Se levas duas, soma
                        as duas.
                    </p>
                </>
            )}
        </div>
    );
}
