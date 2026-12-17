<?php

namespace App\Itineraries;

use App\Models\Itinerary;
use Illuminate\Http\Request;

/**
 * Lembra, na sessão, as rotas "por link" que o visitante abriu com a chave
 * certa, para que as fotos do feed e o GPX também abram.
 */
class ShareLinkAccess
{
    private const KEY = 'itinerary_links';

    public function __construct(private readonly Request $request) {}

    /**
     * Aceita a chave do pedido (`?chave=`) se for a da rota.
     */
    public function grantFromRequest(Itinerary $itinerary): void
    {
        $key = $this->request->query('chave');

        if (! is_string($key) || $itinerary->share_token === null || ! hash_equals($itinerary->share_token, $key)) {
            return;
        }

        if ($this->request->hasSession()) {
            $session = $this->request->session();
            $links = (array) $session->get(self::KEY, []);
            $links[$itinerary->id] = $itinerary->share_token;
            $session->put(self::KEY, $links);
        }
    }

    public function has(Itinerary $itinerary): bool
    {
        if ($itinerary->share_token === null) {
            return false;
        }

        $key = $this->request->query('chave');
        if (is_string($key) && hash_equals($itinerary->share_token, $key)) {
            return true;
        }

        if (! $this->request->hasSession()) {
            return false;
        }

        $links = (array) $this->request->session()->get(self::KEY, []);
        $stored = $links[$itinerary->id] ?? null;

        // Se o dono mudar a chave, o acesso antigo deixa de valer.
        return is_string($stored) && hash_equals($itinerary->share_token, $stored);
    }
}
