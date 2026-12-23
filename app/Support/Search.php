<?php

namespace App\Support;

final class Search
{
    /**
     * Padrão `ilike` para "contém este texto", com os caracteres especiais escapados.
     */
    public static function contains(string $term): string
    {
        return '%'.addcslashes(trim($term), '%_\\').'%';
    }
}
