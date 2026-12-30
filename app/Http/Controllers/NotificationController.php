<?php

namespace App\Http\Controllers;

use App\Notifications\BookingReminder;
use App\Notifications\FeedActivity;
use App\Notifications\SealReceived;
use App\Notifications\WeatherAlert;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Avisos: atividade no feed das rotas, convites, carimbos, lembretes para reservar e mau tempo.
 */
class NotificationController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $notifications = $user->notifications()->simplePaginate(30);

        $page = Inertia::render('notifications', [
            'notifications' => $notifications->through(fn (DatabaseNotification $n) => [
                'id' => $n->id,
                ...$n->data,
                'url' => $this->url($n->data),
                'read' => $n->read_at !== null,
                'created_at' => $n->created_at?->toIso8601String(),
            ]),
        ]);

        // Abrir a página conta como ler: os novos aparecem destacados só desta vez.
        $user->unreadNotifications()->update(['read_at' => now()]);

        return $page;
    }

    public function destroyAll(Request $request): RedirectResponse
    {
        $request->user()->notifications()->delete();

        return back();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function url(array $data): string
    {
        $slug = $data['itinerary']['slug'] ?? null;

        // Comentários (e carimbos neles) num trilho carregado: o trilho está no feed geral.
        if ($slug === null && isset($data['track']) && ($data['target'] ?? null) !== 'track') {
            return URL::route('feed');
        }

        if (($data['kind'] ?? null) === SealReceived::KIND) {
            return match ($data['target'] ?? null) {
                'track' => URL::route('tracks.show', $data['track']['id'] ?? 0),
                'itinerary' => URL::route('itineraries.show', $slug),
                default => URL::route('feed', ['rota' => $slug]),
            };
        }

        return match ($data['kind'] ?? null) {
            WeatherAlert::KIND => URL::route('itineraries.show', array_filter(['itinerary' => $slug, 'dia' => $data['day'] ?? null])),
            BookingReminder::KIND => URL::route('itineraries.plan', array_filter(['itinerary' => $slug, 'dia' => $data['day'] ?? null])),
            FeedActivity::ENTRY, FeedActivity::COMMENT => URL::route('feed', ['rota' => $slug]),
            default => URL::route('itineraries.show', $slug),
        };
    }
}
