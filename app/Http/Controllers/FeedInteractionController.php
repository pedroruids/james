<?php

namespace App\Http\Controllers;

use App\Itineraries\FeedNotifier;
use App\Models\ItineraryEntry;
use App\Models\ItineraryEntryComment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Interação no feed: comentar e gostar das entradas.
 */
class FeedInteractionController extends Controller
{
    public function comment(Request $request, ItineraryEntry $entry, FeedNotifier $notifier): RedirectResponse
    {
        Gate::authorize('interact', $entry);

        $data = $request->validate(['body' => ['required', 'string', 'max:2000']], attributes: ['body' => 'comentário']);

        $comment = new ItineraryEntryComment(['body' => $data['body']]);
        $comment->itinerary_entry_id = $entry->id;
        $comment->user_id = $request->user()->id;
        $comment->save();

        $notifier->commentPosted($comment);

        return back();
    }

    public function destroyComment(ItineraryEntryComment $comment): RedirectResponse
    {
        Gate::authorize('delete', $comment);

        $comment->delete();

        return back();
    }

    /** Gostar ou deixar de gostar. */
    public function like(Request $request, ItineraryEntry $entry): RedirectResponse
    {
        Gate::authorize('interact', $entry);

        $existing = $entry->likes()->where('user_id', $request->user()->id)->first();

        if ($existing) {
            $existing->delete();
        } else {
            $entry->likes()->forceCreate(['user_id' => $request->user()->id]);
        }

        return back();
    }
}
