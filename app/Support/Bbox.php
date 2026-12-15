<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

final class Bbox
{
    /**
     * Lê "oeste,sul,este,norte" (graus WGS84), como em ?bbox=-8.7,41.1,-8.5,41.3.
     *
     * @return array{0: float, 1: float, 2: float, 3: float}|null
     */
    public static function fromQuery(?string $value): ?array
    {
        if ($value === null || $value === '') {
            return null;
        }

        $parts = explode(',', $value);

        if (count($parts) !== 4 || array_filter($parts, fn ($p) => ! is_numeric(trim($p)))) {
            throw ValidationException::withMessages(['bbox' => 'Usa bbox=oeste,sul,este,norte.']);
        }

        [$west, $south, $east, $north] = array_map('floatval', $parts);

        if ($west < -180 || $east > 180 || $south < -90 || $north > 90 || $west > $east || $south > $north) {
            throw ValidationException::withMessages(['bbox' => 'Caixa fora dos limites.']);
        }

        return [$west, $south, $east, $north];
    }
}
