<?php

namespace App\Itineraries;

use App\Enums\ActivityType;
use App\Enums\BatteryAssist;
use App\Enums\TravelMode;
use App\Models\Itinerary;
use App\Models\User;
use Illuminate\Validation\Rule;

/**
 * A bicicleta elétrica com que se faz uma rota: capacidade da bateria e ajuda
 * do motor. As contas da autonomia são feitas no browser (`lib/ebike.ts`),
 * porque mudam enquanto se arrasta o fim de um dia.
 *
 * @phpstan-type EbikeData array{battery_wh: int, assist: string}
 */
class Ebike
{
    public const MIN_WH = 100;

    /** Chega para várias baterias somadas. */
    public const MAX_WH = 5000;

    /**
     * @return array<string, list<mixed>>
     */
    public static function rules(): array
    {
        return [
            'ebike' => ['nullable', 'array:battery_wh,assist'],
            'ebike.battery_wh' => ['required_with:ebike', 'integer', 'min:'.self::MIN_WH, 'max:'.self::MAX_WH],
            'ebike.assist' => ['required_with:ebike', Rule::enum(BatteryAssist::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return ['ebike.battery_wh' => 'bateria', 'ebike.assist' => 'ajuda do motor'];
    }

    /**
     * Guarda a bicicleta na rota; null (ou uma rota a pé) tira-a.
     *
     * @param  array<string, mixed>|null  $ebike  já validado por `rules()`
     */
    public static function save(Itinerary $itinerary, ?array $ebike): void
    {
        $on = $ebike !== null && self::rideable($itinerary->activity_type);

        $itinerary->forceFill([
            'battery_wh' => $on ? (int) $ebike['battery_wh'] : null,
            'battery_assist' => $on ? $ebike['assist'] : null,
        ])->save();
    }

    /**
     * @return EbikeData|null
     */
    public static function of(Itinerary $itinerary): ?array
    {
        // A atividade pode ter passado para a pé depois de se indicar a bateria.
        if ($itinerary->battery_wh === null || ! self::rideable($itinerary->activity_type)) {
            return null;
        }

        return [
            'battery_wh' => $itinerary->battery_wh,
            'assist' => ($itinerary->battery_assist ?? BatteryAssist::Tour)->value,
        ];
    }

    /**
     * A última bicicleta que a pessoa indicou, para não a escrever outra vez.
     *
     * @return EbikeData|null
     */
    public static function lastOf(User $user): ?array
    {
        $itinerary = $user->itineraries()->whereNotNull('battery_wh')->latest('updated_at')->latest('id')->first();

        return $itinerary === null ? null : [
            'battery_wh' => (int) $itinerary->battery_wh,
            'assist' => ($itinerary->battery_assist ?? BatteryAssist::Tour)->value,
        ];
    }

    private static function rideable(ActivityType $activity): bool
    {
        return $activity->travelMode() !== TravelMode::Foot;
    }
}
