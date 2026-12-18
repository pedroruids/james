<?php

namespace App\Notifications;

use App\Models\Itinerary;
use App\Models\Track;
use App\Models\User;
use Illuminate\Notifications\Notification;

/**
 * Aviso no james: alguém publicou no feed de uma rota, comentou uma entrada
 * (de uma rota ou de um trilho carregado, e aí vem `track` em vez de `itinerary`),
 * convidou-nos para uma rota ou entrou numa rota nossa por um link de convite. Fica só na base de dados (página /avisos).
 */
class FeedActivity extends Notification
{
    public const ENTRY = 'entry';

    public const COMMENT = 'comment';

    public const INVITE = 'invite';

    public const JOINED = 'joined';

    public function __construct(
        public readonly string $kind,
        public readonly User $actor,
        public readonly ?Itinerary $itinerary,
        public readonly ?string $title = null,
        public readonly ?string $excerpt = null,
        public readonly ?Track $track = null,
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
            'kind' => $this->kind,
            'actor' => ['id' => $this->actor->id, 'name' => $this->actor->name],
            'itinerary' => $this->itinerary ? ['slug' => $this->itinerary->slug, 'name' => $this->itinerary->name] : null,
            'track' => $this->track ? ['id' => $this->track->id, 'name' => $this->track->name] : null,
            'title' => $this->title,
            'excerpt' => $this->excerpt,
        ];
    }
}
