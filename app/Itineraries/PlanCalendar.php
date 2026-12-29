<?php

namespace App\Itineraries;

use App\Enums\StopKind;
use App\Models\Itinerary;
use App\Models\ItineraryStop;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\URL;

/**
 * Ficheiro iCalendar com os lembretes para reservar e as noites da rota, para
 * o telemóvel avisar mesmo sem abrir o james. Se o dono já terminou a rota,
 * vão só as noites até esse dia.
 */
class PlanCalendar
{
    public function write(Itinerary $itinerary): string
    {
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//james//plano//PT', 'CALSCALE:GREGORIAN'];
        $url = URL::route('itineraries.plan', $itinerary);

        $end = $itinerary->endOf($itinerary->user)?->ended_at?->setTimezone(BookingReminders::TIMEZONE)->toDateString();

        foreach ($itinerary->stops()->with(['leg', 'poi'])->orderBy('id')->get() as $stop) {
            $stop->setRelation('itinerary', $itinerary);
            $details = implode("\n", array_filter([$itinerary->name, BookingReminders::when($stop), $stop->poi?->phone, $stop->poi?->website, $stop->note, $url]));

            if ($stop->booking === ItineraryStop::BOOKING_TODO && $stop->remind_on !== null && $end === null) {
                array_push($lines, ...$this->event("reservar-{$stop->id}", $stop->remind_on, "Reservar: {$stop->name}", $details, [
                    'BEGIN:VALARM', 'ACTION:DISPLAY', self::text('DESCRIPTION', "Reservar: {$stop->name}"),
                    // Às 9 h do próprio dia.
                    'TRIGGER:PT9H', 'END:VALARM',
                ]));
            }

            $night = BookingReminders::date($stop);
            if ($stop->kind === StopKind::Sleep && $night !== null && ($end === null || $night->toDateString() <= $end)) {
                array_push($lines, ...$this->event("dormir-{$stop->id}", $night, "Dormir: {$stop->name}", $details));
            }
        }

        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", array_map(self::fold(...), $lines))."\r\n";
    }

    /**
     * @param  list<string>  $extra
     * @return list<string>
     */
    private function event(string $id, CarbonInterface $day, string $title, string $details, array $extra = []): array
    {
        return [
            'BEGIN:VEVENT',
            "UID:{$id}@james",
            'DTSTAMP:'.now('UTC')->format('Ymd\THis\Z'),
            'DTSTART;VALUE=DATE:'.$day->format('Ymd'),
            'DTEND;VALUE=DATE:'.$day->copy()->addDay()->format('Ymd'),
            self::text('SUMMARY', $title),
            self::text('DESCRIPTION', $details),
            ...$extra,
            'END:VEVENT',
        ];
    }

    private static function text(string $name, string $value): string
    {
        $value = str_replace(["\r\n", "\r"], "\n", $value);

        return $name.':'.str_replace(['\\', ';', ',', "\n"], ['\\\\', '\\;', '\\,', '\\n'], $value);
    }

    /** Linhas até 75 octetos, sem partir carateres (RFC 5545). */
    private static function fold(string $line): string
    {
        $parts = [];
        while (strlen($line) > 73) {
            $part = mb_strcut($line, 0, 73, 'UTF-8');
            $parts[] = $part;
            $line = substr($line, strlen($part));
        }

        return implode("\r\n ", [...$parts, $line]);
    }
}
