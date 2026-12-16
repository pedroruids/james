<?php

namespace Tests\Support;

/**
 * Gera GeoTIFF em mosaico (float32, deflate, preditor 3) como os do
 * Copernicus DEM, para testar o leitor.
 */
class GeoTiffBuilder
{
    /**
     * @param  callable(int, int): float  $value  altitude do píxel (coluna, linha)
     */
    public static function build(
        int $width,
        int $height,
        int $tile,
        float $originLon,
        float $originLat,
        float $scale,
        callable $value,
        int $predictor = 3,
    ): string {
        $across = (int) ceil($width / $tile);
        $down = (int) ceil($height / $tile);

        $tiles = [];
        for ($ty = 0; $ty < $down; $ty++) {
            for ($tx = 0; $tx < $across; $tx++) {
                $raw = '';
                for ($y = 0; $y < $tile; $y++) {
                    $row = [];
                    for ($x = 0; $x < $tile; $x++) {
                        $col = $tx * $tile + $x;
                        $line = $ty * $tile + $y;
                        $row[] = ($col < $width && $line < $height) ? $value($col, $line) : -32767.0;
                    }
                    $raw .= $predictor === 3 ? self::floatPredict($row) : pack('g*', ...$row);
                }
                $tiles[] = (string) gzcompress($raw);
            }
        }

        // Mosaicos logo a seguir ao cabeçalho; o IFD e os valores longos no fim.
        $tilesData = '';
        $offsets = [];
        $counts = [];
        foreach ($tiles as $t) {
            $offsets[] = 8 + strlen($tilesData);
            $counts[] = strlen($t);
            $tilesData .= $t;
        }

        $ifdOffset = 8 + strlen($tilesData);
        $fields = [
            [256, 3, 1, pack('v', $width)],
            [257, 3, 1, pack('v', $height)],
            [258, 3, 1, pack('v', 32)],
            [259, 3, 1, pack('v', 8)],
            [262, 3, 1, pack('v', 1)],
            [277, 3, 1, pack('v', 1)],
            [317, 3, 1, pack('v', $predictor)],
            [322, 3, 1, pack('v', $tile)],
            [323, 3, 1, pack('v', $tile)],
            [324, 4, count($offsets), pack('V*', ...$offsets)],
            [325, 4, count($counts), pack('V*', ...$counts)],
            [339, 3, 1, pack('v', 3)],
            [33550, 12, 3, pack('e3', $scale, $scale, 0.0)],
            [33922, 12, 6, pack('e6', 0.0, 0.0, 0.0, $originLon, $originLat, 0.0)],
            // GeoKeys: RasterType = PixelIsPoint (2), como no Copernicus.
            [34735, 3, 12, pack('v12', 1, 1, 0, 2, 1024, 0, 1, 2, 1025, 0, 1, 2)],
        ];

        $extraStart = $ifdOffset + 2 + count($fields) * 12 + 4;
        $entries = '';
        $extra = '';
        foreach ($fields as [$tag, $type, $n, $payload]) {
            if (strlen($payload) <= 4) {
                $entries .= pack('vvV', $tag, $type, $n).str_pad($payload, 4, "\0");
            } else {
                $entries .= pack('vvVV', $tag, $type, $n, $extraStart + strlen($extra));
                $extra .= $payload;
            }
        }

        return 'II'.pack('vV', 42, $ifdOffset).$tilesData
            .pack('v', count($fields)).$entries.pack('V', 0).$extra;
    }

    /**
     * @param  list<float>  $row
     */
    private static function floatPredict(array $row): string
    {
        $n = count($row);
        $planes = array_fill(0, 4 * $n, 0);
        foreach ($row as $i => $v) {
            $bytes = array_values(unpack('C4', pack('G', $v)) ?: []); // big-endian
            for ($b = 0; $b < 4; $b++) {
                $planes[$b * $n + $i] = $bytes[$b];
            }
        }

        for ($i = 4 * $n - 1; $i > 0; $i--) {
            $planes[$i] = ($planes[$i] - $planes[$i - 1]) & 0xFF;
        }

        return pack('C*', ...$planes);
    }
}
