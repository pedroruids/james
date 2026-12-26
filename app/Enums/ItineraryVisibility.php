<?php

namespace App\Enums;

/**
 * Quem vê uma rota. As rotas por link não aparecem nas listas: só abre quem
 * tem o link com a chave (`share_token`). O dono e os convidados veem sempre.
 */
enum ItineraryVisibility: string
{
    case Public = 'public';
    case Unlisted = 'unlisted';
    case Private = 'private';

    public function label(): string
    {
        return match ($this) {
            self::Public => 'Pública',
            self::Unlisted => 'Quem tiver o link',
            self::Private => 'Só eu e os convidados',
        };
    }

    /**
     * Visibilidade dos trilhos criados para uma rota. Os trilhos não têm
     * "por link": ficam privados e só se veem dentro da rota.
     */
    public function forTracks(): Visibility
    {
        return $this === self::Public ? Visibility::Public : Visibility::Private;
    }
}
