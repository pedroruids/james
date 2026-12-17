<?php

namespace App\Policies;

use App\Models\ItineraryEntryComment;
use App\Models\User;

class ItineraryEntryCommentPolicy
{
    /** Apaga quem escreveu o comentário, o dono da rota e o admin. */
    public function delete(User $user, ItineraryEntryComment $comment): bool
    {
        return $user->id === $comment->user_id
            || $user->is_admin
            || $comment->entry->itinerary->isOwnedBy($user);
    }
}
