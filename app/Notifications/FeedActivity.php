<?php

namespace App\Notifications;

use App\Models\Itinerary;
use App\Models\Track;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Notifications\Notification;

/**
 * Aviso no james: alguém publicou no feed de uma rota, comentou uma entrada
 * (de uma rota ou de um trilho carregado, e aí vem `track` em vez de `itinerary`),
 * convidou-nos para acompanhar ou fazer uma rota, começou-a, terminou-a ou entrou numa rota nossa por um link de convite. Fica só na base de dados (página /avisos).
 */
class FeedActivity extends Notification
{
    public const ENTRY = 'entry';

    public const COMMENT = 'comment';

    public const INVITE = 'invite';

    /** Convite para fazer a rota (o `INVITE` é para acompanhar). */
    public const COMPANION = 'companion';

    public const JOINED = 'joined';

    public const START = 'start';

    public const END = 'end';

    public function __construct(
        public readonly string $kind,
        public readonly User $actor,
        public readonly ?Itinerary $itinerary,
        public readonly ?string $title = null,
        public readonly ?string $excerpt = null,
        public readonly ?Track $track = null,
        public readonly ?CarbonInterface $startedAt = null,
        public readonly ?CarbonInterface $endedAt = null,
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
            ...($this->startedAt ? ['started_at' => $this->startedAt->toIso8601String()] : []),
            ...($this->endedAt ? ['ended_at' => $this->endedAt->toIso8601String()] : []),
        ];
    }
}
