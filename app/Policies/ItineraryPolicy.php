<?php

namespace App\Policies;

use App\Enums\FeedVisibility;
use App\Enums\ItineraryVisibility;
use App\Enums\MemberRole;
use App\Itineraries\ShareLinkAccess;
use App\Models\Itinerary;
use App\Models\User;

/**
 * Quem vê e mexe numa rota: o dono planeia; os convidados veem e, se forem
 * editores, escrevem no feed; as rotas por link abrem para quem tem a chave.
 */
class ItineraryPolicy
{
    public function view(?User $user, Itinerary $itinerary): bool
    {
        return match ($itinerary->visibility) {
            ItineraryVisibility::Public => true,
            ItineraryVisibility::Unlisted => $this->isMemberOrOwner($user, $itinerary)
                || app(ShareLinkAccess::class)->has($itinerary),
            ItineraryVisibility::Private => $this->isMemberOrOwner($user, $itinerary),
        };
    }

    /** O feed pode ser só para o dono e os convidados, mesmo numa rota pública. */
    public function viewFeed(?User $user, Itinerary $itinerary): bool
    {
        if (! $this->view($user, $itinerary)) {
            return false;
        }

        return $itinerary->feed_visibility === FeedVisibility::Route || $this->isMemberOrOwner($user, $itinerary);
    }

    /** Onde se dorme, come e para: diz onde a pessoa vai estar, por isso é só para o dono e os convidados. */
    public function viewPlan(?User $user, Itinerary $itinerary): bool
    {
        return $this->isMemberOrOwner($user, $itinerary);
    }

    /** Escrever no feed: o dono e os convidados editores. */
    public function post(User $user, Itinerary $itinerary): bool
    {
        return $itinerary->isOwnedBy($user) || $itinerary->roleOf($user) === MemberRole::Editor;
    }

    /** Planear (tracks, definições) e gerir a partilha: só o dono. */
    public function update(User $user, Itinerary $itinerary): bool
    {
        return $itinerary->isOwnedBy($user);
    }

    public function delete(User $user, Itinerary $itinerary): bool
    {
        return $itinerary->isOwnedBy($user);
    }

    /** Carimba-se uma rota visível, mas não a própria (como na credencial: o carimbo é dado pelos outros). */
    public function seal(User $user, Itinerary $itinerary): bool
    {
        return $this->view($user, $itinerary) && ! $itinerary->isOwnedBy($user);
    }

    /** Avalia-se uma rota visível, mas não a própria. */
    public function rate(User $user, Itinerary $itinerary): bool
    {
        return $this->view($user, $itinerary) && ! $itinerary->isOwnedBy($user);
    }

    private function isMemberOrOwner(?User $user, Itinerary $itinerary): bool
    {
        return $itinerary->isOwnedBy($user) || $itinerary->roleOf($user) !== null;
    }
}
