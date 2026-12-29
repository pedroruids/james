<?php

namespace App\Policies;

use App\Models\ItineraryEntry;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

class ItineraryEntryPolicy
{
    /**
     * Vê quem vê o feed da rota, ou o trilho carregado (entradas `track`). O
     * início e o fim de uma rota são só para o dono e os convidados.
     */
    public function view(?User $user, ItineraryEntry $entry): bool
    {
        return $entry->itinerary_id !== null
            ? Gate::forUser($user)->allows(in_array($entry->type, ItineraryEntry::INSIDER_TYPES, true) ? 'viewPlan' : 'viewFeed', $entry->itinerary)
            : Gate::forUser($user)->allows('view', $entry->track);
    }

    /** Comentar: quem tem conta e vê a entrada. */
    public function interact(User $user, ItineraryEntry $entry): bool
    {
        return $this->view($user, $entry);
    }

    /** Carimbar: quem pode comentar, mas não a própria entrada. */
    public function seal(User $user, ItineraryEntry $entry): bool
    {
        return $entry->user_id !== $user->id && $this->interact($user, $entry);
    }

    /**
     * Apaga quem escreveu (enquanto puder escrever) e o dono da rota. A entrada
     * de um trilho carregado sai só com o trilho.
     */
    public function delete(User $user, ItineraryEntry $entry): bool
    {
        $itinerary = $entry->itinerary;

        if ($itinerary === null) {
            return false;
        }

        return $itinerary->isOwnedBy($user)
            || ($entry->user_id === $user->id && $user->can('post', $itinerary));
    }
}
