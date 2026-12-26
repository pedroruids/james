<?php

namespace App\Notifications;

use App\Itineraries\BookingReminders;
use App\Models\ItineraryStop;
use Illuminate\Notifications\Notification;

/**
 * Aviso no james: está na altura de reservar onde se vai dormir (ou comer,
 * ou visitar). A reserva faz-se fora do james.
 */
class BookingReminder extends Notification
{
    public const KIND = 'booking';

    public function __construct(public readonly ItineraryStop $stop) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $itinerary = $this->stop->itinerary;

        return [
            'kind' => self::KIND,
            // Não é de ninguém: a app móvel conta com um nome.
            'actor' => ['id' => 0, 'name' => 'james'],
            'itinerary' => ['slug' => $itinerary->slug, 'name' => $itinerary->name],
            'track' => null,
            'title' => $this->stop->name,
            'excerpt' => BookingReminders::when($this->stop),
            'day' => $this->stop->leg?->day,
        ];
    }
}
