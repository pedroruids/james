<?php

namespace App\Courses;

use App\Enums\ActivityType;
use App\Enums\TravelMode;

/**
 * Escreve um percurso FIT ("course"): a linha com distâncias e tempos previstos,
 * e os sítios como avisos (`course_point`).
 *
 * Referência: FIT SDK, "Course File Description". Só inteiros little-endian.
 */
class FitCourseWriter
{
    /** Segundos entre a época Unix e a época FIT (1989-12-31T00:00:00Z). */
    private const FIT_EPOCH_OFFSET = 631065600;

    private const FILE_COURSE = 6;

    /** "development": o james não tem número de fabricante. */
    private const MANUFACTURER = 255;

    /** processed, valid, time, distance e position. */
    private const CAPABILITIES = 31;

    private const NAME_BYTES = 32;

    // Tipos base do FIT.
    private const ENUM = 0x00;

    private const STRING = 0x07;

    private const UINT16 = 0x84;

    private const SINT32 = 0x85;

    private const UINT32 = 0x86;

    private const UINT32Z = 0x8C;

    private string $body = '';

    public function write(Course $course): string
    {
        $this->body = '';
        $start = now()->getTimestamp() - self::FIT_EPOCH_OFFSET;
        $points = $this->timed($course, $start);
        $first = $points[0];
        $last = $points[count($points) - 1];
        $elapsed = $last['time'] - $start;
        [$gain, $loss] = $this->climb($points);

        // file_id
        $this->define(0, 0, [[0, 1, self::ENUM], [1, 2, self::UINT16], [2, 2, self::UINT16], [3, 4, self::UINT32Z], [4, 4, self::UINT32]]);
        $this->body .= pack('CCvvVV', 0, self::FILE_COURSE, self::MANUFACTURER, 0, crc32($course->name) ?: 1, $start);

        // course
        $this->define(1, 31, [[4, 1, self::ENUM], [5, self::NAME_BYTES, self::STRING], [6, 4, self::UINT32Z]]);
        $this->body .= pack('CC', 1, $this->sport($course->activity)).$this->name($course->name).pack('V', self::CAPABILITIES);

        // lap
        $this->define(2, 19, [
            [253, 4, self::UINT32], [2, 4, self::UINT32],
            [3, 4, self::SINT32], [4, 4, self::SINT32], [5, 4, self::SINT32], [6, 4, self::SINT32],
            [7, 4, self::UINT32], [8, 4, self::UINT32], [9, 4, self::UINT32],
            [21, 2, self::UINT16], [22, 2, self::UINT16],
        ]);
        $this->body .= pack('CVV', 2, $start, $start)
            .$this->position($first).$this->position($last)
            .pack('VVVvv', $elapsed * 1000, $elapsed * 1000, (int) round($last['distance_m'] * 100), $gain, $loss);

        // event: começa
        $this->define(3, 21, [[253, 4, self::UINT32], [0, 1, self::ENUM], [1, 1, self::ENUM]]);
        $this->body .= pack('CVCC', 3, $start, 0, 0);

        // course_point: a hora e a distância são as do ponto da linha em frente ao sítio.
        $this->define(4, 32, [
            [254, 2, self::UINT16], [1, 4, self::UINT32], [2, 4, self::SINT32], [3, 4, self::SINT32],
            [4, 4, self::UINT32], [5, 1, self::ENUM], [6, self::NAME_BYTES, self::STRING],
        ]);
        $index = 0;
        foreach ($points as $point) {
            foreach ($point['places'] as $place) {
                $this->body .= pack('CvV', 4, $index++, $point['time'])
                    .$this->position($point)
                    .pack('VC', (int) round($point['distance_m'] * 100), $place->fitType())
                    .$this->name($place->name);
            }
        }

        // record
        $this->define(5, 20, [[253, 4, self::UINT32], [0, 4, self::SINT32], [1, 4, self::SINT32], [2, 2, self::UINT16], [5, 4, self::UINT32]]);
        foreach ($points as $point) {
            $altitude = $point['ele'] === null ? 0xFFFF : max(0, min(0xFFFE, (int) round(($point['ele'] + 500) * 5)));
            $this->body .= pack('CV', 5, $point['time']).$this->position($point)
                .pack('vV', $altitude, (int) round($point['distance_m'] * 100));
        }

        // event: acaba (stop_disable_all)
        $this->body .= pack('CVCC', 3, $last['time'], 0, 9);

        $header = pack('CCvV', 14, 0x20, 2132, strlen($this->body)).'.FIT';
        $file = $header.pack('v', self::crc($header)).$this->body;

        return $file.pack('v', self::crc($file));
    }

    /**
     * A linha com a hora prevista de passagem. Os aparelhos querem horas sempre a
     * crescer, em segundos: os pontos demasiado juntos ficam de fora.
     *
     * @return non-empty-list<array{lon: float, lat: float, ele: float|null, distance_m: float, places: list<CoursePlace>, time: int}>
     */
    private function timed(Course $course, int $start): array
    {
        $points = $course->points();
        $count = count($points);
        if ($count < 2) {
            throw new \InvalidArgumentException('Um percurso precisa de pelo menos dois pontos.');
        }

        $total = $points[$count - 1]['distance_m'];
        [$gain] = $this->climb($points);
        $mode = $course->activity->travelMode() ?? TravelMode::Foot;
        $pace = $total > 0 ? $mode->minutes($total, $gain) * 60 / $total : 0.0;

        $timed = [];
        $previous = $start - 1;
        foreach ($points as $i => $point) {
            $time = $start + (int) floor($point['distance_m'] * $pace);
            $keep = $point['places'] !== [] || $i === $count - 1;

            if ($time > $previous || $keep) {
                $previous = max($time, $previous + 1);
                $timed[] = [...$point, 'time' => $previous];
            }
        }

        return $timed === [] ? throw new \LogicException('O último ponto fica sempre.') : $timed;
    }

    /**
     * @param  list<array{ele: float|null}>  $points
     * @return array{int, int}
     */
    private function climb(array $points): array
    {
        $gain = $loss = 0.0;
        for ($i = 1; $i < count($points); $i++) {
            $step = ($points[$i]['ele'] ?? 0.0) - ($points[$i - 1]['ele'] ?? $points[$i]['ele'] ?? 0.0);
            $step > 0 ? $gain += $step : $loss -= $step;
        }

        return [(int) min(0xFFFE, round($gain)), (int) min(0xFFFE, round($loss))];
    }

    private function sport(ActivityType $activity): int
    {
        return match ($activity) {
            ActivityType::Mtb, ActivityType::Gravel, ActivityType::Road => 2,
            ActivityType::Running => 1,
            ActivityType::Walking => 11,
            ActivityType::Hiking, ActivityType::Pilgrimage => 17,
            ActivityType::Other => 0,
        };
    }

    /**
     * Mensagem de definição.
     *
     * @param  list<array{int, int, int}>  $fields  [número, tamanho, tipo base]
     */
    private function define(int $local, int $global, array $fields): void
    {
        $this->body .= pack('CCCvC', 0x40 | $local, 0, 0, $global, count($fields));
        foreach ($fields as $field) {
            $this->body .= pack('CCC', ...$field);
        }
    }

    /**
     * @param  array{lat: float, lon: float}  $point
     */
    private function position(array $point): string
    {
        // pack('V') de um negativo dá o complemento para dois, que é o sint32.
        return pack('VV', self::semicircles($point['lat']), self::semicircles($point['lon']));
    }

    private static function semicircles(float $degrees): int
    {
        return (int) round($degrees * 2 ** 31 / 180);
    }

    private function name(string $name): string
    {
        // mb_strcut não parte uma letra com acento ao meio.
        return str_pad(mb_strcut($name, 0, self::NAME_BYTES - 1, 'UTF-8'), self::NAME_BYTES, "\0");
    }

    /** CRC-16 do FIT (polinómio 0xA001, começa em 0). */
    private static function crc(string $data): int
    {
        static $table = null;
        $table ??= array_map(function (int $byte) {
            for ($bit = 0; $bit < 8; $bit++) {
                $byte = $byte & 1 ? ($byte >> 1) ^ 0xA001 : $byte >> 1;
            }

            return $byte;
        }, range(0, 255));

        $crc = 0;
        for ($i = 0, $length = strlen($data); $i < $length; $i++) {
            $crc = ($crc >> 8) ^ $table[($crc ^ ord($data[$i])) & 0xFF];
        }

        return $crc;
    }
}
