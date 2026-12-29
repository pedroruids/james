<?php

namespace App\Itineraries;

use App\Models\ItineraryEntry;
use App\Models\ItineraryStop;
use App\Notifications\BookingReminder;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Date;

/**
 * Lembretes para reservar: avisa o dono da rota no dia que escolheu, uma vez.
 * Quem já terminou a rota não é avisado; se a retomar, os que faltam voltam.
 */
class BookingReminders
{
    /** Os dias contam-se pela hora de Portugal continental. */
    public const TIMEZONE = 'Europe/Lisbon';

    public static function today(): string
    {
        return Date::now(self::TIMEZONE)->toDateString();
    }

    public function send(): int
    {
        $sent = 0;

        ItineraryStop::query()
            ->where('booking', ItineraryStop::BOOKING_TODO)
            ->where('remind_on', '<=', self::today())
            ->whereNull('reminded_at')
            ->whereDoesntHave('itinerary.entries', fn ($q) => $q
                ->where('type', ItineraryEntry::TYPE_END)
                ->whereColumn('itinerary_entries.user_id', 'itineraries.user_id'))
            ->with(['itinerary.user', 'leg'])
            ->chunkById(100, function ($stops) use (&$sent) {
                foreach ($stops as $stop) {
                    // Marca primeiro: dois comandos ao mesmo tempo não avisam duas vezes.
                    $claimed = ItineraryStop::query()->whereKey($stop->id)->whereNull('reminded_at')
                        ->update(['reminded_at' => now()]);

                    if ($claimed === 1) {
                        $stop->itinerary->user->notify(new BookingReminder($stop));
                        $sent++;
                    }
                }
            });

        return $sent;
    }

    /** "Dia 3, 12 de maio", ou o que se souber. */
    public static function when(ItineraryStop $stop): ?string
    {
        $day = $stop->leg?->day;
        if ($day === null) {
            return null;
        }

        $date = self::date($stop);

        return "Dia {$day}".($date === null ? '' : ', '.$date->locale('pt')->isoFormat('D [de] MMMM'));
    }

    /** A data da paragem, se a rota tiver data de início. */
    public static function date(ItineraryStop $stop): ?CarbonInterface
    {
        $day = $stop->leg?->day;
        $start = $stop->itinerary->starts_on;

        return $day === null || $start === null ? null : $start->copy()->addDays($day - 1);
    }
}
