<?php

namespace App\Http\Controllers\Api;

use App\Enums\ItineraryVisibility;
use App\Enums\MemberRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\EndItineraryRequest;
use App\Http\Requests\StartItineraryRequest;
use App\Itineraries\DayPlan;
use App\Itineraries\FeedActions;
use App\Itineraries\ItineraryPresenter;
use App\Itineraries\RouteRecordings;
use App\Models\Itinerary;
use App\Models\ItineraryMember;
use App\Models\Track;
use App\Support\Search;
use App\Tracks\TrackPlaces;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ItineraryController extends Controller
{
    /**
     * GET /api/itineraries?q=texto&mine=1: rotas visíveis; `mine` são as minhas e as partilhadas comigo.
     */
    public function index(Request $request, ItineraryPresenter $presenter): JsonResponse
    {
        $user = $request->user();

        $page = Itinerary::query()
            ->visibleTo($user)
            // A app mostra os Caminhos num separador próprio.
            ->unless($request->boolean('caminhos', true), fn ($q) => $q->withoutOfficial())
            ->when($request->boolean('mine'), fn ($q) => $user
                ? $q->where(fn ($q) => $q
                    ->where('itineraries.user_id', $user->id)
                    ->orWhereIn('itineraries.id', ItineraryMember::query()->select('itinerary_id')->where('user_id', $user->id)))
                : $q->whereRaw('false'))
            ->when($request->string('q')->trim()->isNotEmpty(), fn ($q) => $q
                ->where('itineraries.name', 'ilike', Search::contains($request->string('q')->toString())))
            ->with('user:id,name')
            ->withTotals()
            ->withCount('seals')
            ->latest()
            ->latest('id')
            ->simplePaginate(24);

        return response()->json([
            'data' => array_map(fn (Itinerary $i) => $presenter->listItem($i), $page->items()),
            'next_page' => $page->hasMorePages() ? $page->currentPage() + 1 : null,
        ]);
    }

    /**
     * GET /api/itineraries/{slug}: rota com tracks (geometria), totais, feed e POIs à volta.
     */
    public function show(
        Request $request,
        Itinerary $itinerary,
        ItineraryPresenter $presenter,
        DayPlan $plan,
        RouteRecordings $recordings,
    ): JsonResponse {
        Gate::forUser($request->user())->authorize('view', $itinerary);

        $user = $request->user();

        $data = $presenter->full($itinerary, $user);

        return response()->json([
            'data' => [...$data, 'entries' => array_map(ItineraryPresenter::forApp(...), $data['entries'])],
            'meta' => [
                'seals' => $itinerary->sealSummary($user, withNames: true),
                'can_seal' => $user?->can('seal', $itinerary) ?? false,
                'can_post' => $user?->can('post', $itinerary) ?? false,
                'can_start' => $user?->can('start', $itinerary) ?? false,
                // Quem faz a rota e quando começou; null para quem não foi convidado.
                'crew' => $presenter->crew($itinerary, $user),
                // Plano oficial de um Caminho: de onde se parte para planear a própria rota.
                'caminho' => $itinerary->caminho === null ? null : [
                    'slug' => $itinerary->caminho->slug,
                    'name' => $itinerary->caminho->name,
                    'kind' => $itinerary->caminho->kind,
                    'param' => $itinerary->mode?->param(),
                ],
                'can_edit' => $user?->can('update', $itinerary) ?? false,
                // Só para o dono e os convidados: onde se dorme e come, quem foi convidado e o que já se fez.
                'stops' => $user?->can('viewPlan', $itinerary) ? $plan->stops($itinerary) : null,
                'members' => $user?->can('viewPlan', $itinerary) ? $this->members($itinerary) : null,
                'done' => $recordings->done($itinerary, $user),
            ],
        ]);
    }

    /**
     * POST /api/itineraries/{slug}/start: comecei a rota, agora ou em `started_at` (ISO 8601).
     * Repetir acerta a hora. Devolve quem faz a rota.
     */
    public function start(StartItineraryRequest $request, Itinerary $itinerary, FeedActions $actions, ItineraryPresenter $presenter): JsonResponse
    {
        $actions->start($request->user(), $itinerary, $request->startedAt());

        return response()->json(['data' => $presenter->crew($itinerary, $request->user())]);
    }

    /**
     * DELETE /api/itineraries/{slug}/start: afinal não comecei.
     */
    public function undoStart(Request $request, Itinerary $itinerary, ItineraryPresenter $presenter): JsonResponse
    {
        Gate::authorize('start', $itinerary);

        $itinerary->startOf($request->user())?->delete();

        return response()->json(['data' => $presenter->crew($itinerary, $request->user())]);
    }

    /**
     * POST /api/itineraries/{slug}/end: terminei a rota, agora ou em `ended_at` (ISO 8601), com `reason` opcional.
     * Repetir acerta a hora e o motivo. Devolve quem faz a rota.
     */
    public function end(EndItineraryRequest $request, Itinerary $itinerary, FeedActions $actions, ItineraryPresenter $presenter): JsonResponse
    {
        $actions->end($request->user(), $itinerary, $request->endedAt(), $request->validated('reason'));

        return response()->json(['data' => $presenter->crew($itinerary, $request->user())]);
    }

    /**
     * DELETE /api/itineraries/{slug}/end: afinal continuo.
     */
    public function undoEnd(Request $request, Itinerary $itinerary, ItineraryPresenter $presenter): JsonResponse
    {
        Gate::authorize('start', $itinerary);

        $itinerary->endOf($request->user())?->delete();

        return response()->json(['data' => $presenter->crew($itinerary, $request->user())]);
    }

    /**
     * PATCH /api/itineraries/{slug}: quem vê a rota e quando se parte.
     */
    public function update(Request $request, Itinerary $itinerary): JsonResponse
    {
        Gate::authorize('update', $itinerary);

        $itinerary->update($request->validate([
            'visibility' => ['sometimes', 'required', Rule::enum(ItineraryVisibility::class)],
            'starts_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ], attributes: ['visibility' => 'visibilidade', 'starts_on' => 'data de início']));

        return response()->json(['data' => [
            'visibility' => $itinerary->visibility->value,
            'starts_on' => $itinerary->starts_on?->toDateString(),
            'share_url' => $this->shareUrl($itinerary),
        ]]);
    }

    /**
     * GET /api/itineraries/{slug}/share: o endereço para partilhar (com a chave, nas rotas por link).
     */
    public function share(Itinerary $itinerary): JsonResponse
    {
        Gate::authorize('update', $itinerary);

        return response()->json(['data' => ['url' => $this->shareUrl($itinerary)]]);
    }

    /**
     * POST /api/itineraries/{slug}/invites: link de convite, para enviar por mensagem.
     * Um link serve várias pessoas, por isso repetir devolve o que já existe.
     */
    public function invite(Request $request, Itinerary $itinerary): JsonResponse
    {
        Gate::authorize('update', $itinerary);

        $data = $request->validate(['role' => ['required', Rule::enum(MemberRole::class)]]);
        $invite = $itinerary->invites()->firstOrCreate(['role' => $data['role']], ['created_by_id' => $request->user()->id]);

        return response()->json(['data' => ['url' => URL::route('itineraries.invites.accept', $invite)]]);
    }

    /**
     * POST /api/itineraries/{slug}/legs: juntar um trilho à rota, como último dia.
     */
    public function addLeg(Request $request, Itinerary $itinerary, TrackPlaces $places): JsonResponse
    {
        Gate::authorize('update', $itinerary);

        $data = $request->validate(['track_id' => ['required', 'integer']]);
        $track = Track::query()->visibleTo($request->user())->whereKey((int) $data['track_id'])->first()
            ?? throw ValidationException::withMessages(['track_id' => 'Esse trilho não existe ou é privado.']);

        $leg = $itinerary->addLeg($track);
        $places->copyTo($itinerary, $track, $request->user(), $leg);

        return response()->json(['data' => ['leg_id' => $leg->id, 'day' => $leg->day]], 201);
    }

    /** Para quem não tem a chave: a rota pública abre sem ela, a privada só para convidados. */
    private function shareUrl(Itinerary $itinerary): string
    {
        return URL::route('itineraries.show', array_filter([
            'itinerary' => $itinerary->slug,
            'chave' => $itinerary->visibility === ItineraryVisibility::Unlisted ? $itinerary->share_token : null,
        ]));
    }

    /**
     * Convidados, sem os emails.
     *
     * @return list<array{user: array{id: int, name: string}, role: string, role_label: string}>
     */
    private function members(Itinerary $itinerary): array
    {
        return array_values($itinerary->members()->with('user:id,name')->oldest()->oldest('id')->get()
            ->map(fn (ItineraryMember $m) => [
                'user' => ['id' => $m->user->id, 'name' => $m->user->name],
                'role' => $m->role->value,
                'role_label' => $m->role->label(),
            ])->all());
    }
}
