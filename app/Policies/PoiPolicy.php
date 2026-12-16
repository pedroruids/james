<?php

namespace App\Policies;

use App\Models\Poi;
use App\Models\PoiClaim;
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

    /** O dono do sítio (depois de aprovado) e o admin podem editar a ficha. */
    public function update(User $user, Poi $poi): bool
    {
        return $user->is_admin || ($poi->owner_id !== null && $user->id === $poi->owner_id);
    }

    /**
     * Pedir para gerir a ficha: só fichas aprovadas, ainda sem dono, e sem
     * outro pedido nosso à espera.
     */
    public function claim(User $user, Poi $poi): bool
    {
        return $poi->isApproved()
            && $poi->owner_id === null
            && ! $poi->claims()->where('user_id', $user->id)->where('status', PoiClaim::STATUS_PENDING)->exists();
    }

    /** Só se avalia o que está aprovado, e não o que nós próprios propusemos. */
    public function rate(User $user, Poi $poi): bool
    {
        return $poi->isApproved() && $user->id !== $poi->user_id && $user->id !== $poi->owner_id;
    }
}
