<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Poi;
use App\Models\PoiClaim;
use App\Pois\PoiPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Fila de moderação: propostas de POIs da comunidade à espera de aprovação.
 */
class PoiModerationController extends Controller
{
    /** Distância (m) a que outro POI da mesma categoria conta como possível duplicado. */
    private const DUPLICATE_RADIUS_M = 75;

    public function index(PoiPresenter $presenter): Response
    {
        Gate::authorize('moderate');

        $pending = Poi::query()
            ->where('status', Poi::STATUS_PENDING)
            ->withCoordinates()
            ->with(['category', 'user:id,name'])
            ->oldest()
            ->limit(100)
            ->get();

        $duplicates = $this->possibleDuplicates($pending->modelKeys());

        return Inertia::render('admin/pois', [
            'pending' => $pending->map(fn (Poi $poi) => [
                ...$presenter->detail($poi),
                'duplicates' => $duplicates[$poi->id] ?? [],
            ])->values(),
            'reviewedToday' => Poi::query()->whereDate('reviewed_at', today())->count(),
            'claims' => PoiClaim::query()
                ->where('status', PoiClaim::STATUS_PENDING)
                ->with(['poi.category', 'user:id,name,email'])
                ->oldest()
                ->limit(100)
                ->get()
                ->map(fn (PoiClaim $claim) => [
                    'id' => $claim->id,
                    'message' => $claim->message,
                    'created_at' => $claim->created_at?->toIso8601String(),
                    'user' => ['name' => $claim->user->name, 'email' => $claim->user->email],
                    'poi' => [
                        'id' => $claim->poi->id,
                        'name' => $claim->poi->name,
                        'category' => $claim->poi->category->name,
                        'address' => $claim->poi->address,
                        'website' => $claim->poi->website,
                        'phone' => $claim->poi->phone,
                    ],
                ])
                ->values(),
        ]);
    }

    /**
     * PATCH admin/pedidos/{claim}: aprovar ou recusar um pedido para gerir uma ficha.
     */
    public function reviewClaim(Request $request, PoiClaim $claim): RedirectResponse
    {
        Gate::authorize('moderate');

        if ($claim->status !== PoiClaim::STATUS_PENDING) {
            return back();
        }

        $data = $request->validate([
            'status' => ['required', Rule::in([PoiClaim::STATUS_APPROVED, PoiClaim::STATUS_REJECTED])],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $claim->review($request->user(), $data['status'], $data['note'] ?? null);

        return back();
    }

    public function update(Request $request, Poi $poi): RedirectResponse
    {
        Gate::authorize('review', $poi);

        $data = $request->validate([
            'status' => ['required', Rule::in([Poi::STATUS_APPROVED, Poi::STATUS_REJECTED])],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $poi->review($request->user(), $data['status'], $data['note'] ?? null);

        return back();
    }

    /**
     * POIs aprovados da mesma categoria muito perto de cada proposta.
     *
     * @param  array<int, int>  $ids
     * @return array<int, list<array{id: int, name: string, distance_m: int}>>
     */
    private function possibleDuplicates(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $rows = DB::select(<<<SQL
            SELECT p.id AS pending_id, o.id, o.name,
                ROUND(ST_Distance(p.location::geography, o.location::geography)) AS distance_m
            FROM pois p
            JOIN pois o ON o.id <> p.id
                AND o.poi_category_id = p.poi_category_id
                AND o.status = 'approved'
                AND ST_DWithin(p.location::geography, o.location::geography, ?)
            WHERE p.id IN ({$placeholders})
            ORDER BY distance_m
            SQL, [self::DUPLICATE_RADIUS_M, ...$ids]);

        $result = [];
        foreach ($rows as $row) {
            $row = (array) $row;
            $result[(int) $row['pending_id']][] = [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'distance_m' => (int) $row['distance_m'],
            ];
        }

        return $result;
    }
}
