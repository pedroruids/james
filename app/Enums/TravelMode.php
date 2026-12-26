<?php

namespace App\Enums;

/**
 * Como se faz um Caminho. Cada modo tem o seu plano de etapas.
 */
enum TravelMode: string
{
    case Foot = 'foot';
    case Bike = 'bike';

    public function label(): string
    {
        return match ($this) {
            self::Foot => 'A pé',
            self::Bike => 'De bicicleta',
        };
    }

    /** Valor de `?modo=` nos endereços. */
    public function param(): string
    {
        return match ($this) {
            self::Foot => 'pe',
            self::Bike => 'bicicleta',
        };
    }

    public static function fromParam(mixed $param): ?self
    {
        foreach (self::cases() as $mode) {
            if ($mode->param() === $param) {
                return $mode;
            }
        }

        return null;
    }

    /**
     * Estimativa de tempo (minutos), igual a `estimateTimes` no frontend:
     * a pé 4,5 km/h + 10 min por cada 100 m de subida; de bicicleta 14 km/h + 1 min por 12 m.
     */
    public function minutes(float $distanceM, float $gainM): float
    {
        return match ($this) {
            self::Foot => $distanceM / 75 + $gainM / 10,
            self::Bike => $distanceM / 1000 / 14 * 60 + $gainM / 12,
        };
    }

    /** Tempo em movimento (minutos) de uma etapa normal, para sugerir quantos dias. */
    public function dailyMinutes(): int
    {
        return match ($this) {
            self::Foot => 390,
            self::Bike => 360,
        };
    }

    /** Distância mínima até Santiago (km) para pedir a Compostela. */
    public function compostelaKm(): int
    {
        return match ($this) {
            self::Foot => 100,
            self::Bike => 200,
        };
    }
}
