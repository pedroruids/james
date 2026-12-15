<?php

namespace App\Enums;

enum ActivityType: string
{
    case Hiking = 'hiking';
    case Walking = 'walking';
    case Pilgrimage = 'pilgrimage';
    case Running = 'running';
    case Mtb = 'mtb';
    case Gravel = 'gravel';
    case Road = 'road';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Hiking => 'Caminhada',
            self::Walking => 'Passeio a pé',
            self::Pilgrimage => 'Peregrinação',
            self::Running => 'Corrida / trail',
            self::Mtb => 'BTT',
            self::Gravel => 'Gravel',
            self::Road => 'Estrada',
            self::Other => 'Outro',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $type) => ['value' => $type->value, 'label' => $type->label()],
            self::cases(),
        );
    }
}
