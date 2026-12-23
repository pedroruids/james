<?php

namespace App\Http\Controllers;

use App\Itineraries\FeedActions;
use App\Models\ItineraryEntry;
use App\Models\ItineraryEntryComment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Interação no feed: comentar as entradas (os carimbos estão no SealController).
 */
class FeedInteractionController extends Controller
{
    public function comment(Request $request, ItineraryEntry $entry, FeedActions $actions): RedirectResponse
    {
        Gate::authorize('interact', $entry);

        $data = $request->validate(['body' => ['required', 'string', 'max:2000']], attributes: ['body' => 'comentário']);

        $actions->comment($request->user(), $entry, $data['body']);

        return back();
    }

    public function destroyComment(ItineraryEntryComment $comment): RedirectResponse
    {
        Gate::authorize('delete', $comment);

        $comment->delete();

        return back();
    }
}
