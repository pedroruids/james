<?php

namespace App\Tracks\Parsers;

use App\Tracks\ParsedTrack;
use App\Tracks\TrackParseException;
use App\Tracks\TrackPoint;
use DateTimeImmutable;

/**
 * Leitor mínimo do protocolo FIT (Garmin, Wahoo, Hammerhead Karoo...).
 *
 * Só lê o que é preciso para um trilho: mensagens "record" (posição,
 * altitude, tempo, frequência cardíaca) e o nome de um "course".
 * Ignora campos de developer e restantes mensagens.
 *
 * Referência: FIT SDK, "Flexible & Interoperable Data Transfer Protocol".
 */
class FitParser implements TrackParser
{
    private const MSG_RECORD = 20;

    private const MSG_COURSE = 31;

    /** Segundos entre a época Unix e a época FIT (1989-12-31T00:00:00Z). */
    private const FIT_EPOCH_OFFSET = 631065600;

    private const SEMICIRCLES_TO_DEGREES = 180 / 2 ** 31;

    private string $data;

    private int $pos;

    private int $end;

    public function parse(string $contents): ParsedTrack
    {
        $this->data = $contents;
        $this->pos = 0;

        $headerSize = $this->readHeader();
        $this->pos = $headerSize;

        /** @var array<int, array{global: int, bigEndian: bool, fields: list<array{0:int,1:int}>, devSize: int}> $definitions */
        $definitions = [];
        $lastTimestamp = null;
        $points = [];
        $name = null;

        while ($this->pos < $this->end) {
            $header = ord($this->data[$this->pos++]);

            if ($header & 0x80) {
                // Cabeçalho de timestamp comprimido: sempre uma mensagem de dados.
                $local = ($header >> 5) & 0x03;
                $offset = $header & 0x1F;

                if ($lastTimestamp !== null) {
                    $timestamp = ($lastTimestamp & ~0x1F) + $offset;
                    if ($offset < ($lastTimestamp & 0x1F)) {
                        $timestamp += 0x20;
                    }
                    $lastTimestamp = $timestamp;
                }

                $values = $this->readData($definitions, $local);
                if ($lastTimestamp !== null) {
                    $values[253] ??= $lastTimestamp;
                }
            } elseif ($header & 0x40) {
                $definitions[$header & 0x0F] = $this->readDefinition((bool) ($header & 0x20));

                continue;
            } else {
                $local = $header & 0x0F;
                $values = $this->readData($definitions, $local);
            }

            $global = $definitions[$local]['global'];

            if (is_int($values[253] ?? null) && $global !== self::MSG_COURSE) {
                $lastTimestamp = $values[253];
            }

            if ($global === self::MSG_RECORD) {
                $point = $this->recordToPoint($values);
                if ($point !== null) {
                    $points[] = $point;
                }
            } elseif ($global === self::MSG_COURSE && isset($values[5]) && is_string($values[5])) {
                $name = $values[5] !== '' ? $values[5] : null;
            }
        }

        if (count($points) < 2) {
            throw new TrackParseException('O ficheiro FIT não tem pontos GPS suficientes.');
        }

        return new ParsedTrack('fit', $points, $name);
    }

    private function readHeader(): int
    {
        if (strlen($this->data) < 12) {
            throw new TrackParseException('O ficheiro não é um FIT válido.');
        }

        $headerSize = ord($this->data[0]);

        if (! in_array($headerSize, [12, 14], true) || substr($this->data, 8, 4) !== '.FIT') {
            throw new TrackParseException('O ficheiro não é um FIT válido.');
        }

        $dataSize = $this->uint32(substr($this->data, 4, 4), false);
        $this->end = min($headerSize + $dataSize, strlen($this->data));

        return $headerSize;
    }

    /**
     * @return array{global: int, bigEndian: bool, fields: list<array{0:int,1:int}>, devSize: int}
     */
    private function readDefinition(bool $hasDeveloperFields): array
    {
        $this->pos++; // reservado
        $bigEndian = ord($this->take(1)) === 1;
        $global = $this->uint16($this->take(2), $bigEndian);
        $count = ord($this->take(1));

        $fields = [];
        for ($i = 0; $i < $count; $i++) {
            $def = $this->take(3);
            $fields[] = [ord($def[0]), ord($def[1])]; // [número do campo, tamanho]
        }

        $devSize = 0;
        if ($hasDeveloperFields) {
            $devCount = ord($this->take(1));
            for ($i = 0; $i < $devCount; $i++) {
                $devSize += ord($this->take(3)[1]);
            }
        }

        return ['global' => $global, 'bigEndian' => $bigEndian, 'fields' => $fields, 'devSize' => $devSize];
    }

    /**
     * @param  array<int, array{global: int, bigEndian: bool, fields: list<array{0:int,1:int}>, devSize: int}>  $definitions
     * @return array<int, int|string|null>
     */
    private function readData(array $definitions, int $local): array
    {
        $definition = $definitions[$local]
            ?? throw new TrackParseException('Ficheiro FIT corrompido (mensagem sem definição).');

        $values = [];
        foreach ($definition['fields'] as [$number, $size]) {
            $values[$number] = $this->decode(
                $this->take($size),
                $number,
                $definition['global'],
                $definition['bigEndian'],
            );
        }

        $this->pos += $definition['devSize'];

        return $values;
    }

    private function decode(string $bytes, int $field, int $global, bool $bigEndian): int|string|null
    {
        $size = strlen($bytes);

        // Nome do curso: string terminada em \0.
        if ($global === self::MSG_COURSE && $field === 5) {
            return rtrim(explode("\0", $bytes, 2)[0]);
        }

        if ($size === 1) {
            $value = ord($bytes);

            return $value === 0xFF ? null : $value;
        }

        if ($size === 2) {
            $value = $this->uint16($bytes, $bigEndian);

            return $value === 0xFFFF ? null : $value;
        }

        if ($size === 4) {
            $value = $this->uint32($bytes, $bigEndian);

            // Latitude/longitude são sint32.
            if ($global === self::MSG_RECORD && ($field === 0 || $field === 1)) {
                if ($value === 0x7FFFFFFF) {
                    return null;
                }

                return $value >= 0x80000000 ? $value - 0x100000000 : $value;
            }

            return $value === 0xFFFFFFFF ? null : $value;
        }

        return null;
    }

    /**
     * @param  array<int, int|string|null>  $values
     */
    private function recordToPoint(array $values): ?TrackPoint
    {
        $lat = $values[0] ?? null;
        $lon = $values[1] ?? null;

        if (! is_int($lat) || ! is_int($lon)) {
            return null; // registo sem GPS (ex.: em interior, só sensores)
        }

        $altitude = $values[78] ?? $values[2] ?? null;
        $timestamp = $values[253] ?? null;
        $heartRate = $values[3] ?? null;

        return new TrackPoint(
            lat: $lat * self::SEMICIRCLES_TO_DEGREES,
            lon: $lon * self::SEMICIRCLES_TO_DEGREES,
            elevation: is_int($altitude) ? $altitude / 5 - 500 : null,
            time: is_int($timestamp)
                ? (new DateTimeImmutable)->setTimestamp($timestamp + self::FIT_EPOCH_OFFSET)
                : null,
            heartRate: is_int($heartRate) ? $heartRate : null,
        );
    }

    private function uint16(string $bytes, bool $bigEndian): int
    {
        $value = unpack($bigEndian ? 'n' : 'v', $bytes);

        return is_array($value) && is_int($value[1]) ? $value[1] : throw new TrackParseException('Ficheiro FIT corrompido.');
    }

    private function uint32(string $bytes, bool $bigEndian): int
    {
        $value = unpack($bigEndian ? 'N' : 'V', $bytes);

        return is_array($value) && is_int($value[1]) ? $value[1] : throw new TrackParseException('Ficheiro FIT corrompido.');
    }

    private function take(int $length): string
    {
        if ($this->pos + $length > strlen($this->data)) {
            throw new TrackParseException('Ficheiro FIT truncado.');
        }

        $bytes = substr($this->data, $this->pos, $length);
        $this->pos += $length;

        return $bytes;
    }
}
