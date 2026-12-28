<?php

namespace App\Http\Controllers;

use App\Enums\MemberRole;
use App\Itineraries\FeedNotifier;
use App\Models\Itinerary;
use App\Models\ItineraryInvite;
use App\Models\ItineraryMember;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Partilha de uma rota: convidados (por email de quem já tem conta), links de
 * convite (para quem ainda não tem) e a chave do link das rotas "por link".
 */
class ItinerarySharingController extends Controller
{
    public function storeMember(Request $request, Itinerary $itinerary, FeedNotifier $notifier): RedirectResponse
    {
        Gate::authorize('update', $itinerary);

        $data = $request->validate([
            'email' => ['required', 'email'],
            'role' => ['required', Rule::enum(MemberRole::class)],
        ], attributes: ['email' => 'email', 'role' => 'permissão']);

        $user = User::query()->whereRaw('LOWER(email) = ?', [mb_strtolower($data['email'])])->first();

        if ($user === null) {
            throw ValidationException::withMessages([
                'email' => 'Ainda não há ninguém no james com este email. Cria um link de convite e envia-lho.',
            ]);
        }

        if ($itinerary->isOwnedBy($user)) {
            throw ValidationException::withMessages(['email' => 'Esta rota já é tua.']);
        }

        $member = $itinerary->addMember($user, MemberRole::from($data['role']), $request->user(), downgrade: true);

        if ($member?->wasRecentlyCreated || $this->becameCompanion($member)) {
            $notifier->memberAdded($member, $request->user());
        }

        return back();
    }

    public function updateMember(Request $request, Itinerary $itinerary, ItineraryMember $member, FeedNotifier $notifier): RedirectResponse
    {
        Gate::authorize('update', $itinerary);

        $data = $request->validate(['role' => ['required', Rule::enum(MemberRole::class)]]);
        $member->update(['role' => $data['role']]);

        if ($this->becameCompanion($member)) {
            $notifier->memberAdded($member, $request->user());
        }

        return back();
    }

    /** Quem só acompanhava passou a fazer a rota: também é um convite. */
    private function becameCompanion(?ItineraryMember $member): bool
    {
        return $member !== null && $member->wasChanged('role') && $member->role === MemberRole::Companion;
    }

    /** O dono tira um convidado, ou o convidado sai da rota. */
    public function destroyMember(Request $request, Itinerary $itinerary, ItineraryMember $member): RedirectResponse
    {
        $leaving = $member->user_id === $request->user()->id;
        abort_unless($leaving || $request->user()->can('update', $itinerary), 403);

        $member->delete();

        return $leaving && ! $request->user()->can('view', $itinerary->fresh())
            ? to_route('dashboard')
            : back();
    }

    public function storeInvite(Request $request, Itinerary $itinerary): RedirectResponse
    {
        Gate::authorize('update', $itinerary);

        $data = $request->validate(['role' => ['required', Rule::enum(MemberRole::class)]]);
        $itinerary->invites()->create(['role' => $data['role'], 'created_by_id' => $request->user()->id]);

        return back();
    }

    public function destroyInvite(Itinerary $itinerary, ItineraryInvite $invite): RedirectResponse
    {
        Gate::authorize('update', $itinerary);

        $invite->delete();

        return back();
    }

    /** Nova chave para o link: quem tinha o antigo deixa de conseguir abrir. */
    public function regenerateLink(Itinerary $itinerary): RedirectResponse
    {
        Gate::authorize('update', $itinerary);

        $itinerary->regenerateShareToken();

        return back();
    }

    /** Abrir um link de convite: passa a convidado e vai para a rota. */
    public function accept(Request $request, ItineraryInvite $invite, FeedNotifier $notifier): RedirectResponse
    {
        $itinerary = $invite->itinerary;
        $member = $itinerary->addMember($request->user(), $invite->role, $invite->created_by_id ? User::find($invite->created_by_id) : null);

        if ($member?->wasRecentlyCreated) {
            $invite->increment('uses');
            $notifier->memberJoined($member);
        }

        return to_route('itineraries.show', $itinerary);
    }
}
