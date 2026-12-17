<?php

namespace App\Enums;

/**
 * Convidado de uma rota: vê a rota e o feed, e o `Editor` também escreve no feed.
 */
enum MemberRole: string
{
    case Viewer = 'viewer';
    case Editor = 'editor';

    public function label(): string
    {
        return match ($this) {
            self::Viewer => 'Vê',
            self::Editor => 'Vê e escreve no feed',
        };
    }
}
