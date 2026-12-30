<?php

namespace App\Weather;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Os avisos oficiais que apanham um trilho num certo período.
 *
 * @phpstan-import-type Alert from DayForecast
 */
class WarningsOnTrack
{
    /**
     * Um por fenómeno: o de nível mais alto, com as zonas por onde o trilho passa.
     *
     * @return list<Alert>
     */
    public function between(int $trackId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = DB::select(<<<'SQL'
            SELECT w.kind, w.level, w.source, w.area, w.text, w.starts_at, w.ends_at
            FROM weather_warnings w
            JOIN tracks t ON t.id = ? AND w.geom && t.geom AND ST_Intersects(w.geom, ST_Force2D(t.geom))
            WHERE w.starts_at < ? AND w.ends_at > ?
            ORDER BY array_position(ARRAY['red', 'orange', 'yellow'], w.level::text), w.starts_at, w.id
            SQL, [$trackId, $to->toIso8601String(), $from->toIso8601String()]);

        $alerts = [];
        foreach ($rows as $row) {
            $kind = Kind::from($row->kind);

            if (isset($alerts[$row->kind])) {
                $alerts[$row->kind]['areas'][] = $row->area;

                continue;
            }

            $alerts[$row->kind] = [
                'kind' => $kind->value,
                'level' => (string) $row->level,
                'title' => $kind->label(),
                'advice' => $kind->advice(),
                'text' => $row->text,
                'source' => $row->source === OfficialWarnings::IPMA_FIRE ? OfficialWarnings::IPMA : (string) $row->source,
                'areas' => [$row->area],
                'when' => self::when(CarbonImmutable::parse($row->starts_at), CarbonImmutable::parse($row->ends_at), $from, $to),
            ];
        }

        return array_values(array_map(function (array $alert) {
            $areas = array_values(array_unique($alert['areas']));
            unset($alert['areas']);

            return [...$alert, 'area' => implode(', ', array_slice($areas, 0, 3)).(count($areas) > 3 ? '…' : '')];
        }, $alerts));
    }

    /** "das 15:00 às 21:00", "até às 10:00"... dentro do dia que se vai andar. */
    private static function when(CarbonImmutable $start, CarbonImmutable $end, CarbonImmutable $from, CarbonImmutable $to): string
    {
        // Os fins vêm muitas vezes como 23:59:59.
        [$a, $b] = [$start->setTimezone($from->getTimezone()), $end->addSecond()->setTimezone($from->getTimezone())];

        return match (true) {
            $a <= $from && $b >= $to => 'todo o dia',
            $a <= $from => "até às {$b->format('H:i')}",
            $b >= $to => "a partir das {$a->format('H:i')}",
            default => "das {$a->format('H:i')} às {$b->format('H:i')}",
        };
    }
}
