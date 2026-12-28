<?php

namespace App\Enums;

/**
 * Convidado de uma rota: quem acompanha (vê a rota e o feed, e o `Editor`
 * também escreve) e o companheiro, que faz a rota e confirma quando começou.
 */
enum MemberRole: string
{
    case Viewer = 'viewer';
    case Editor = 'editor';
    case Companion = 'companion';

    public function label(): string
    {
        return match ($this) {
            self::Viewer => 'Acompanha',
            self::Editor => 'Acompanha e escreve no feed',
            self::Companion => 'Faz a rota',
        };
    }

    public function canPost(): bool
    {
        return $this !== self::Viewer;
    }

    /** Se este papel dá mais do que o outro (um convite nunca tira o que já se tem). */
    public function isAbove(self $other): bool
    {
        $rank = fn (self $role) => array_search($role, self::cases(), true);

        return $rank($this) > $rank($other);
    }
}
