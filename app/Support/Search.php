<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class Search
{
    /** Letras com acentos e as mesmas sem eles, para "geres" encontrar "Gerês". */
    private const ACCENTS = 'áàâãäéèêëíìîïóòôõöúùûüçñ';

    private const PLAIN = 'aaaaaeeeeiiiiooooouuuucn';

    /**
     * Padrão `ilike` para "contém este texto", com os caracteres especiais escapados.
     */
    public static function contains(string $term): string
    {
        return '%'.addcslashes(trim($term), '%_\\').'%';
    }

    /**
     * A coluna contém este texto, sem ligar a maiúsculas nem a acentos.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  literal-string  $column
     * @return Builder<TModel>
     */
    public static function whereContains(Builder $query, string $column, string $text): Builder
    {
        return $query->whereRaw("translate(lower({$column}), ?, ?) LIKE translate(lower(?), ?, ?)", [
            self::ACCENTS, self::PLAIN, self::contains($text), self::ACCENTS, self::PLAIN,
        ]);
    }
}
