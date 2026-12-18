<?php

namespace App\Policies;

use App\Models\ItineraryEntryComment;
use App\Models\User;

class ItineraryEntryCommentPolicy
{
    /** Carimbar: quem pode comentar a entrada, mas não o próprio comentário. */
    public function seal(User $user, ItineraryEntryComment $comment): bool
    {
        return $comment->user_id !== $user->id && $user->can('interact', $comment->entry);
    }

    /** Apaga quem escreveu o comentário, o dono da rota (ou do trilho) e o admin. */
    public function delete(User $user, ItineraryEntryComment $comment): bool
    {
        return $user->id === $comment->user_id
            || $user->is_admin
            || $comment->entry->isOwnedBy($user);
    }
}
