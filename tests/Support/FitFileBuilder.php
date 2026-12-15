<?php

namespace Tests\Support;

/**
 * Gera ficheiros FIT mínimos para testes do leitor.
 */
class FitFileBuilder
{
    private string $records = '';

    private int $lastTimestamp = 0;

    /**
     * Definição de "record" (msg 20): timestamp, lat, long, enhanced_altitude, heart_rate.
     */
    public function recordDefinition(int $local = 0, bool $bigEndian = false): self
    {
        $u16 = $bigEndian ? 'n' : 'v';

        $this->records .= chr(0x40 | $local)
            .chr(0)
            .chr($bigEndian ? 1 : 0)
            .pack($u16, 20)
            .chr(5)
            .chr(253).chr(4).chr(0x86)
            .chr(0).chr(4).chr(0x85)
            .chr(1).chr(4).chr(0x85)
            .chr(78).chr(4).chr(0x86)
            .chr(3).chr(1).chr(0x02);

        return $this;
    }

    /**
     * Definição de "record" sem timestamp (para cabeçalhos comprimidos).
     */
    public function compressedRecordDefinition(int $local = 1): self
    {
        $this->records .= chr(0x40 | $local)
            .chr(0).chr(0)
            .pack('v', 20)
            .chr(3)
            .chr(0).chr(4).chr(0x85)
            .chr(1).chr(4).chr(0x85)
            .chr(78).chr(4).chr(0x86);

        return $this;
    }

    public function courseName(string $name): self
    {
        $field = str_pad(substr($name, 0, 15), 16, "\0");

        $this->records .= chr(0x40 | 2).chr(0).chr(0).pack('v', 31).chr(1)
            .chr(5).chr(16).chr(0x07);
        $this->records .= chr(2).$field;

        return $this;
    }

    public function record(float $lat, float $lon, ?float $ele, int $unixTime, ?int $hr = null, int $local = 0, bool $bigEndian = false): self
    {
        $u32 = $bigEndian ? 'N' : 'V';
        $fitTime = $unixTime - 631065600;
        $this->lastTimestamp = $fitTime;

        $this->records .= chr($local)
            .pack($u32, $fitTime)
            .pack($u32, self::semicircles($lat))
            .pack($u32, self::semicircles($lon))
            .pack($u32, $ele === null ? 0xFFFFFFFF : (int) round(($ele + 500) * 5))
            .chr($hr ?? 0xFF);

        return $this;
    }

    /**
     * Registo com cabeçalho de timestamp comprimido (+$seconds, máx. 31).
     */
    public function compressedRecord(float $lat, float $lon, float $ele, int $seconds, int $local = 1): self
    {
        $timestamp = $this->lastTimestamp + $seconds;
        $this->lastTimestamp = $timestamp;

        $this->records .= chr(0x80 | ($local << 5) | ($timestamp & 0x1F))
            .pack('V', self::semicircles($lat))
            .pack('V', self::semicircles($lon))
            .pack('V', (int) round(($ele + 500) * 5));

        return $this;
    }

    public function build(): string
    {
        $header = chr(14).chr(0x20).pack('v', 2132).pack('V', strlen($this->records)).'.FIT'.pack('v', 0);

        return $header.$this->records.pack('v', 0);
    }

    private static function semicircles(float $degrees): int
    {
        $value = (int) round($degrees * (2 ** 31) / 180);

        return $value < 0 ? $value + 2 ** 32 : $value;
    }
}
