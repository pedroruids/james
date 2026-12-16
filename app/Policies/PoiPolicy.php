<?php

namespace App\Policies;

use App\Models\Poi;
use App\Models\User;

class PoiPolicy
{
    /** Aprovados são públicos; uma proposta só a vê quem a fez e o admin. */
    public function view(?User $user, Poi $poi): bool
    {
        return $poi->isApproved() || ($user !== null && ($user->is_admin || $user->id === $poi->user_id));
    }

    public function review(User $user, Poi $poi): bool
    {
        return $user->is_admin;
    }

    /** Quem propôs pode desistir enquanto não for aprovado; o admin pode sempre apagar. */
    public function delete(User $user, Poi $poi): bool
    {
        return $user->is_admin || ($user->id === $poi->user_id && ! $poi->isApproved());
    }

    /** Só se avalia o que está aprovado, e não o que nós próprios propusemos. */
    public function rate(User $user, Poi $poi): bool
    {
        return $poi->isApproved() && $user->id !== $poi->user_id;
    }
}
