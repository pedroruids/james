<?php

namespace App\Itineraries;

use App\Models\Itinerary;
use App\Models\ItineraryEntry;
use App\Models\ItineraryEntryComment;
use App\Models\Track;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Comentar, carimbar e começar uma rota, com os respetivos avisos. Usado pelo site e pela API.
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
     * Diz que a pessoa começou a rota. Dizer outra vez só acerta a hora, sem novo aviso.
     */
    public function start(User $user, Itinerary $itinerary, ?CarbonInterface $at = null): ItineraryEntry
    {
        Gate::forUser($user)->authorize('start', $itinerary);

        $entry = DB::transaction(function () use ($user, $itinerary, $at) {
            // Dois toques seguidos no botão não criam dois inícios.
            Itinerary::query()->whereKey($itinerary->id)->lockForUpdate()->first();

            $entry = $itinerary->startOf($user)
                ?? new ItineraryEntry(['type' => ItineraryEntry::TYPE_START, 'title' => 'Começou a rota']);
            $entry->itinerary_id = $itinerary->id;
            $entry->user_id = $user->id;
            $entry->started_at = Carbon::instance($at ?? now())->utc();
            $entry->save();

            return $entry;
        });

        if ($entry->wasRecentlyCreated) {
            $this->notifier->routeStarted($entry);
        }

        return $entry;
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
