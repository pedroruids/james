<?php

namespace App\Policies;

use App\Models\ItineraryEntry;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

class ItineraryEntryPolicy
{
    public function view(?User $user, ItineraryEntry $entry): bool
    {
        return Gate::forUser($user)->allows('viewFeed', $entry->itinerary);
    }

    /** Comentar: quem tem conta e vê o feed da rota. */
    public function interact(User $user, ItineraryEntry $entry): bool
    {
        return Gate::forUser($user)->allows('viewFeed', $entry->itinerary);
    }

    /** Carimbar: quem pode comentar, mas não a própria entrada. */
    public function seal(User $user, ItineraryEntry $entry): bool
    {
        return $entry->user_id !== $user->id && $this->interact($user, $entry);
    }

    /** Apaga quem escreveu (enquanto puder escrever) e o dono da rota. */
    public function delete(User $user, ItineraryEntry $entry): bool
    {
        $itinerary = $entry->itinerary;

        return $itinerary->isOwnedBy($user)
            || ($entry->user_id === $user->id && $user->can('post', $itinerary));
    }
}
