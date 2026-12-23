<?php

namespace App\Itineraries;

use App\Models\Itinerary;
use App\Models\ItineraryEntry;
use App\Models\ItineraryEntryComment;
use App\Models\Track;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Comentar e carimbar, com os respetivos avisos. Usado pelo site e pela API.
 */
class FeedActions
{
    public function __construct(private readonly FeedNotifier $notifier) {}

    public function comment(User $user, ItineraryEntry $entry, string $body): ItineraryEntryComment
    {
        Gate::forUser($user)->authorize('interact', $entry);

        $comment = new ItineraryEntryComment(['body' => $body]);
        $comment->itinerary_entry_id = $entry->id;
        $comment->user_id = $user->id;
        $comment->save();

        $this->notifier->commentPosted($comment);

        return $comment;
    }

    /**
     * Carimba ou tira o carimbo. Um trilho carregado carimba-se no próprio trilho.
     */
    public function toggleSeal(User $user, ItineraryEntry|ItineraryEntryComment|Itinerary|Track $sealable): ItineraryEntry|ItineraryEntryComment|Itinerary|Track
    {
        if ($sealable instanceof ItineraryEntry && $sealable->track_id && $sealable->track) {
            $sealable = $sealable->track;
        }

        Gate::forUser($user)->authorize('seal', $sealable);

        $seal = $sealable->toggleSeal($user);

        if ($seal) {
            $this->notifier->sealed($seal->setRelation('sealable', $sealable)->setRelation('user', $user));
        }

        return $sealable;
    }
}
