<?php

namespace App\Enums;

/**
 * Quanta ajuda se pede ao motor de uma bicicleta elétrica. O que cada nível
 * gasta está em `resources/js/lib/ebike.ts`.
 */
enum BatteryAssist: string
{
    case Eco = 'eco';
    case Tour = 'tour';
    case Turbo = 'turbo';
}
