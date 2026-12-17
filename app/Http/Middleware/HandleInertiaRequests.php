<?php

namespace App\Http\Middleware;

use App\Models\Poi;
use App\Models\PoiClaim;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user(),
            ],
            // Propostas de POIs à espera do admin (só para quem modera).
            'moderation' => fn () => $request->user()?->is_admin
                ? [
                    'pendingPois' => Poi::query()->where('status', Poi::STATUS_PENDING)->count(),
                    'pendingClaims' => PoiClaim::query()->where('status', PoiClaim::STATUS_PENDING)->count(),
                ]
                : null,
            // Avisos por ler (feed das rotas e convites).
            'unreadNotifications' => fn () => $request->user()?->unreadNotifications()->count() ?? 0,
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
