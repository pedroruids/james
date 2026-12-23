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

    /** Distância mínima até Santiago (km) para pedir a Compostela. */
    public function compostelaKm(): int
    {
        return match ($this) {
            self::Foot => 100,
            self::Bike => 200,
        };
    }
}
