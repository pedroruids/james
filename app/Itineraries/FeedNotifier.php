<?php

namespace App\Itineraries;

use App\Enums\MemberRole;
use App\Models\Itinerary;
use App\Models\ItineraryEntry;
use App\Models\ItineraryEntryComment;
use App\Models\ItineraryMember;
use App\Models\Seal;
use App\Models\Track;
use App\Models\User;
use App\Notifications\FeedActivity;
use App\Notifications\SealReceived;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Decide quem é avisado da atividade no feed. Quem fez a ação nunca é avisado.
 */
class FeedNotifier
{
    /** Nova entrada: o dono da rota e os convidados. */
    public function entryPosted(ItineraryEntry $entry): void
    {
        $itinerary = $entry->itinerary;
        $ids = $itinerary->members()->pluck('user_id')->push($itinerary->user_id);

        $this->send($ids, $entry->user_id, new FeedActivity(
            FeedActivity::ENTRY,
            $entry->user,
            $itinerary,
            $entry->title,
            $this->excerpt($entry->body),
        ));
    }

    /** Alguém começou a rota: o dono e os convidados. Os companheiros são convidados a confirmar o seu. */
    public function routeStarted(ItineraryEntry $entry): void
    {
        $itinerary = $entry->itinerary;
        $ids = $itinerary->members()->pluck('user_id')->push($itinerary->user_id);

        $this->send($ids, $entry->user_id, new FeedActivity(
            FeedActivity::START,
            $entry->user,
            $itinerary,
            startedAt: $entry->started_at,
        ));
    }

    /** Alguém terminou a rota: o dono e os convidados. */
    public function routeEnded(ItineraryEntry $entry): void
    {
        $itinerary = $entry->itinerary;
        $ids = $itinerary->members()->pluck('user_id')->push($itinerary->user_id);

        $this->send($ids, $entry->user_id, new FeedActivity(
            FeedActivity::END,
            $entry->user,
            $itinerary,
            $entry->title,
            $this->excerpt($entry->body),
            endedAt: $entry->ended_at,
        ));
    }

    /** Novo comentário: quem publicou a entrada, o dono da rota (ou do trilho) e quem já comentou. */
    public function commentPosted(ItineraryEntryComment $comment): void
    {
        $entry = $comment->entry;
        $ids = $entry->comments()->pluck('user_id')
            ->push($entry->user_id, $entry->itinerary->user_id ?? $entry->user_id);

        // Só quem ainda vê a entrada (um convidado pode ter saído, um trilho pode ter ficado privado).
        $recipients = User::query()->whereIn('id', $ids->unique())->get()
            ->filter(fn (User $u) => $u->can('view', $entry));

        $this->send($recipients->pluck('id'), $comment->user_id, new FeedActivity(
            FeedActivity::COMMENT,
            $comment->user,
            $entry->itinerary,
            $entry->title,
            $this->excerpt($comment->body),
            $entry->track,
        ));
    }

    /** Convite aceite ou feito pelo dono: avisa o convidado (se não foi ele próprio). */
    public function memberAdded(ItineraryMember $member, ?User $by): void
    {
        if ($by === null || $by->id === $member->user_id) {
            return;
        }

        $kind = $member->role === MemberRole::Companion ? FeedActivity::COMPANION : FeedActivity::INVITE;
        $member->user->notify(new FeedActivity($kind, $by, $member->itinerary));
    }

    /** Alguém entrou por um link de convite: avisa o dono. */
    public function memberJoined(ItineraryMember $member): void
    {
        $itinerary = $member->itinerary;
        $itinerary->user->notify(new FeedActivity(FeedActivity::JOINED, $member->user, $itinerary));
    }

    /** Carimbo novo: avisa o autor da coisa carimbada (nunca é quem carimbou, ver as policies). */
    public function sealed(Seal $seal): void
    {
        $sealable = $seal->sealable;
        $actor = $seal->user;

        $notification = match (true) {
            $sealable instanceof ItineraryEntry => new SealReceived(
                $actor, 'entry', $sealable->itinerary, title: $sealable->title, excerpt: $this->excerpt($sealable->body),
            ),
            $sealable instanceof ItineraryEntryComment => new SealReceived(
                $actor, 'comment', $sealable->entry->itinerary, $sealable->entry->track,
                title: $sealable->entry->title, excerpt: $this->excerpt($sealable->body),
            ),
            $sealable instanceof Itinerary => new SealReceived($actor, 'itinerary', $sealable),
            $sealable instanceof Track => new SealReceived($actor, 'track', track: $sealable),
            default => null,
        };

        $ownerId = $sealable?->getAttribute('user_id');

        if ($notification === null || $ownerId === null || (int) $ownerId === $actor->id) {
            return;
        }

        $this->send(collect([$ownerId]), $actor->id, $notification);
    }

    /**
     * @param  Collection<int, mixed>  $ids
     */
    private function send(Collection $ids, int $actorId, FeedActivity|SealReceived $notification): void
    {
        $users = User::query()
            ->whereIn('id', $ids->map(fn ($id) => (int) $id)->unique()->reject(fn (int $id) => $id === $actorId)->values())
            ->get();

        Notification::send($users, $notification);
    }

    private function excerpt(?string $text): ?string
    {
        return $text === null || $text === '' ? null : Str::limit(trim($text), 140);
    }
}
