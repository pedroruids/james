<?php

namespace App\Enums;

/**
 * Quem vê o feed de uma rota: quem vê a rota, ou só o dono e os convidados.
 */
enum FeedVisibility: string
{
    case Route = 'route';
    case Members = 'members';

    public function label(): string
    {
        return match ($this) {
            self::Route => 'Quem vê a rota',
            self::Members => 'Só eu e os convidados',
        };
    }
}
