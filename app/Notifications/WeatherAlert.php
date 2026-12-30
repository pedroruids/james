<?php

namespace App\Notifications;

use App\Models\Itinerary;
use App\Models\ItineraryTrack;
use Illuminate\Notifications\Notification;

/**
 * Aviso no james, na véspera: amanhã há mau tempo no dia da rota.
 *
 * @phpstan-import-type Alert from \App\Weather\DayForecast
 */
class WeatherAlert extends Notification
{
    public const KIND = 'weather';

    /**
     * @param  non-empty-list<Alert>  $alerts  o pior primeiro
     */
    public function __construct(
        public readonly Itinerary $itinerary,
        public readonly ItineraryTrack $leg,
        public readonly array $alerts,
    ) {}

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
        $worst = $this->alerts[0];

        return [
            'kind' => self::KIND,
            // Não é de ninguém: a app móvel conta com um nome.
            'actor' => ['id' => 0, 'name' => 'james'],
            'itinerary' => ['slug' => $this->itinerary->slug, 'name' => $this->itinerary->name],
            'track' => null,
            'title' => 'Amanhã: '.mb_strtolower(implode(', ', array_column($this->alerts, 'title'))),
            'excerpt' => "Dia {$this->leg->day}, {$worst['when']}. {$worst['advice']}",
            'day' => $this->leg->day,
            'alerts' => array_map(fn (array $a) => ['kind' => $a['kind'], 'level' => $a['level']], $this->alerts),
        ];
    }
}
