<?php

namespace App\Notifications;

use App\Models\Itinerary;
use App\Models\Track;
use App\Models\User;
use Illuminate\Notifications\Notification;

/**
 * Aviso no james: alguém carimbou uma entrada, um comentário, uma rota ou um
 * trilho nosso. Fica só na base de dados (página /avisos), com `kind` = seal.
 */
class SealReceived extends Notification
{
    public const KIND = 'seal';

    /**
     * @param  'entry'|'comment'|'itinerary'|'track'  $target
     */
    public function __construct(
        public readonly User $actor,
        public readonly string $target,
        public readonly ?Itinerary $itinerary = null,
        public readonly ?Track $track = null,
        public readonly ?string $title = null,
        public readonly ?string $excerpt = null,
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
        return [
            'kind' => self::KIND,
            'target' => $this->target,
            'actor' => ['id' => $this->actor->id, 'name' => $this->actor->name],
            'itinerary' => $this->itinerary ? ['slug' => $this->itinerary->slug, 'name' => $this->itinerary->name] : null,
            'track' => $this->track ? ['id' => $this->track->id, 'name' => $this->track->name] : null,
            'title' => $this->title,
            'excerpt' => $this->excerpt,
        ];
    }
}
