<?php

namespace App\Policies;

use App\Enums\Visibility;
use App\Models\Track;
use App\Models\User;

class TrackPolicy
{
    public function view(?User $user, Track $track): bool
    {
        return $track->visibility === Visibility::Public || $user?->id === $track->user_id;
    }

    public function delete(User $user, Track $track): bool
    {
        return $user->id === $track->user_id;
    }
}
