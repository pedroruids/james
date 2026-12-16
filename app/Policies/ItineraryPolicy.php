<?php

namespace App\Policies;

use App\Enums\Visibility;
use App\Models\Itinerary;
use App\Models\User;

class ItineraryPolicy
{
    public function view(?User $user, Itinerary $itinerary): bool
    {
        return $itinerary->visibility === Visibility::Public || $user?->id === $itinerary->user_id;
    }

    /**
     * Por agora só o dono planeia e escreve no feed da rota.
     */
    public function update(User $user, Itinerary $itinerary): bool
    {
        return $user->id === $itinerary->user_id;
    }

    public function delete(User $user, Itinerary $itinerary): bool
    {
        return $user->id === $itinerary->user_id;
    }

    /** Avalia-se uma rota visível, mas não a própria. */
    public function rate(User $user, Itinerary $itinerary): bool
    {
        return $this->view($user, $itinerary) && $user->id !== $itinerary->user_id;
    }
}
