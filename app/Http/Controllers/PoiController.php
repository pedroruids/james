<?php

namespace App\Http\Controllers;

use App\Models\Poi;
use App\Models\PoiCategory;
use App\Models\PoiClaim;
use App\Pois\MapLink;
use App\Pois\PoiPresenter;
use App\Support\Bbox;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * POIs: mapa com camadas por categoria, ficha do POI e propostas da comunidade.
 */
class PoiController extends Controller
{
    public function __construct(private readonly PoiPresenter $presenter) {}

    public function index(Request $request): Response
    {
        return Inertia::render('pois/index', [
            'categories' => $this->categories(),
            'focus' => $request->filled(['lat', 'lon'])
                ? ['lat' => (float) $request->query('lat'), 'lon' => (float) $request->query('lon')]
                : null,
        ]);
    }

    /**
     * GET pois/mapa?bbox=...: GeoJSON com os aprovados e as minhas propostas.
     */
    public function map(Request $request): JsonResponse
    {
        $bbox = Bbox::fromQuery($request->query('bbox'))
            ?? throw ValidationException::withMessages(['bbox' => 'Indica a caixa do mapa.']);

        $pois = Poi::query()
            ->visibleTo($request->user())
            ->where('status', '!=', Poi::STATUS_REJECTED)
            ->inBbox($bbox)
            ->withCoordinates()
            ->with('category:id,slug,name,icon,group')
            ->limit(2000)
            ->get();

        return response()->json([
            'type' => 'FeatureCollection',
            'features' => $pois->map(fn (Poi $poi) => $this->presenter->feature($poi))->all(),
        ]);
    }

    public function create(Request $request): Response
    {
        $mine = Poi::query()
            ->where('user_id', $request->user()->id)
            ->with('category:id,name,group')
            ->latest()
            ->limit(50)
            ->get()
            ->map(fn (Poi $poi) => [
                'id' => $poi->id,
                'name' => $poi->name,
                'category' => $poi->category->name,
                'status' => $poi->status,
                'review_note' => $poi->review_note,
                'created_at' => $poi->created_at?->toIso8601String(),
            ]);

        return Inertia::render('pois/create', [
            'categories' => $this->categories(),
            'myProposals' => $mine,
            'isAdmin' => $request->user()->is_admin,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'poi_category_id' => ['required', 'exists:poi_categories,id'],
            'name' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'address' => ['nullable', 'string', 'max:255'],
            'website' => ['nullable', 'url:http,https', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lon' => ['required', 'numeric', 'between:-180,180'],
        ], [
            'lat.required' => 'Marca o local no mapa.',
            'lon.required' => 'Marca o local no mapa.',
        ], [
            'poi_category_id' => 'categoria',
            'name' => 'nome',
            'website' => 'site',
            'phone' => 'telefone',
        ]);

        $user = $request->user();
        $poi = new Poi(collect($data)->except(['lat', 'lon'])->all());
        $poi->user_id = $user->id;
        // O que o admin carrega entra já aprovado; o resto fica à espera de moderação.
        $poi->source = $user->is_admin ? Poi::SOURCE_ADMIN : Poi::SOURCE_COMMUNITY;
        $poi->status = $user->is_admin ? Poi::STATUS_APPROVED : Poi::STATUS_PENDING;
        $poi->setLocation((float) $data['lat'], (float) $data['lon'])->save();

        if ($user->is_admin) {
            $poi->review($user, Poi::STATUS_APPROVED);
        }

        return to_route('pois.show', $poi->id);
    }

    public function show(Request $request, int $poi): Response
    {
        $model = Poi::query()->withCoordinates()->with(['category', 'user:id,name'])->findOrFail($poi);
        Gate::authorize('view', $model);

        $user = $request->user();

        return Inertia::render('pois/show', [
            'poi' => $this->presenter->detail($model),
            'ratings' => $model->ratingSummary($user),
            'can' => [
                'review' => $user?->can('review', $model) ?? false,
                'delete' => $user?->can('delete', $model) ?? false,
                'rate' => $user?->can('rate', $model) ?? false,
                'update' => $user?->can('update', $model) ?? false,
                'claim' => $user?->can('claim', $model) ?? false,
            ],
            'myClaim' => $user ? $model->claims()->where('user_id', $user->id)->latest('id')->first(['status', 'review_note', 'created_at']) : null,
        ]);
    }

    /**
     * POST pois/{poi}/gerir: "sou o dono, quero gerir esta ficha".
     */
    public function claim(Request $request, Poi $poi): RedirectResponse
    {
        Gate::authorize('claim', $poi);

        $data = $request->validate([
            'message' => ['required', 'string', 'min:20', 'max:1000'],
        ], [
            'message.required' => 'Conta-nos como estás ligado a este sítio.',
            'message.min' => 'Conta-nos um pouco mais (pelo menos 20 caracteres).',
        ]);

        $claim = new PoiClaim(['message' => $data['message']]);
        $claim->forceFill(['poi_id' => $poi->id, 'user_id' => $request->user()->id])->save();

        return to_route('pois.show', $poi->id);
    }

    public function edit(Poi $poi): Response
    {
        Gate::authorize('update', $poi);

        $model = Poi::query()->withCoordinates()->with(['category', 'user:id,name'])->findOrFail($poi->id);

        return Inertia::render('pois/edit', [
            'poi' => $this->presenter->detail($model),
        ]);
    }

    /**
     * PATCH pois/{poi}: o dono (ou o admin) atualiza a ficha.
     */
    public function update(Request $request, Poi $poi): RedirectResponse
    {
        Gate::authorize('update', $poi);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:2000'],
            'address' => ['nullable', 'string', 'max:250'],
            'website' => ['nullable', 'url:http,https', 'max:250'],
            'phone' => ['nullable', 'string', 'max:32'],
            'opening_hours' => ['nullable', 'string', 'max:500'],
            'stamps' => ['boolean'],
        ], [
            'website.url' => 'Indica um endereço completo, por exemplo https://exemplo.pt.',
        ], ['name' => 'nome', 'description' => 'descrição', 'address' => 'morada', 'phone' => 'telefone', 'opening_hours' => 'horário']);

        $poi->fill($data)->save();

        return to_route('pois.show', $poi->id);
    }

    public function destroy(Request $request, Poi $poi): RedirectResponse
    {
        Gate::authorize('delete', $poi);

        $poi->delete();

        return $request->user()->is_admin
            ? to_route('admin.pois.index')
            : to_route('pois.create');
    }

    /**
     * @return list<array{id: int, slug: string, name: string, group: string, icon: string|null}>
     */
    private function categories(): array
    {
        return array_values(PoiCategory::query()->orderBy('group')->orderBy('name')
            ->get(['id', 'slug', 'name', 'group', 'icon'])
            ->map(fn (PoiCategory $c) => [
                'id' => $c->id,
                'slug' => $c->slug,
                'name' => $c->name,
                'group' => $c->group,
                'icon' => $c->icon,
            ])
            ->all());
    }

    /** Nome e local de um link do Google Maps ou do Apple Maps. */
    public function mapLink(Request $request, MapLink $links): JsonResponse
    {
        $data = $request->validate(['url' => ['required', 'string', 'max:2000']]);

        return response()->json($links->read($data['url']) ?? abort(422, 'Não é um link de mapa.'));
    }
}
