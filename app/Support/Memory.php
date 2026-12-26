<?php

namespace App\Support;

class Memory
{
    /**
     * Garante memória para um trilho com centenas de milhares de pontos: um
     * GPX de 20 MB passa dos 128 MB que o PHP dá por omissão. Nunca baixa o limite.
     */
    public static function forLargeTracks(): void
    {
        $current = ini_parse_quantity((string) ini_get('memory_limit'));

        if ($current > 0 && $current < ini_parse_quantity('512M')) {
            ini_set('memory_limit', '512M');
        }
    }
}
