<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Notifications\FeedActivity;
use App\Notifications\WeatherAlert;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Notifications\DatabaseNotification;

class NotificationController extends Controller
{
    /**
     * GET /api/notifications: avisos, mais recentes primeiro. Ler não os marca como lidos.
     */
    public function index(Request $request): JsonResponse
    {
        $page = $request->user()->notifications()->simplePaginate(30);

        return response()->json([
            'data' => array_map(fn (DatabaseNotification $n) => [
                'id' => $n->id,
                ...self::forApp($n->data),
                'read' => $n->read_at !== null,
                'created_at' => $n->created_at?->toIso8601String(),
            ], $page->items()),
            'next_page' => $page->hasMorePages() ? $page->currentPage() + 1 : null,
        ]);
    }

    /**
     * As versões já instaladas da app não conhecem os avisos `end` e `weather`: recebem
     * uma publicação, e as novas olham para `ended_at` e `alerts`.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function forApp(array $data): array
    {
        return in_array($data['kind'] ?? null, [FeedActivity::END, WeatherAlert::KIND], true) ? [...$data, 'kind' => FeedActivity::ENTRY] : $data;
    }

    /**
     * POST /api/notifications/read
     */
    public function markAsRead(Request $request): Response
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return response()->noContent();
    }
}
