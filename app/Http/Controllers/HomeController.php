<?php

namespace App\Http\Controllers;

use App\Enums\CaminhoKind;
use App\Itineraries\CaminhoPresenter;
use App\Models\Caminho;
use App\Models\Track;
use App\Tracks\TrackFilters;
use App\Tracks\TrackStarts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Primeira visita: o que se faz no james, sem pedir conta.
 */
class HomeController extends Controller
{
    private const CAMINHOS = 4;

    public function __invoke(Request $request, CaminhoPresenter $caminhos): Response|RedirectResponse
    {
        if ($request->user()) {
            return to_route('dashboard');
        }

        $published = Caminho::query()->has('plans');
        // Uma amostra dos dois grupos: Grandes Rotas até metade, o resto Caminhos de Santiago.
        $routes = (clone $published)->where('kind', CaminhoKind::GrandeRota)->orderBy('position')->limit(intdiv(self::CAMINHOS, 2))->get();
        $santiago = (clone $published)->where('kind', CaminhoKind::Santiago)->orderBy('position')->limit(self::CAMINHOS - $routes->count())->get();

        return Inertia::render('welcome', [
            'caminhos' => $santiago->concat($routes)
                ->map(fn (Caminho $c) => $caminhos->summary($c)),
            'caminhosCount' => $published->count(),
            'starts' => TrackStarts::of(TrackFilters::withoutCaminhos(Track::query()->visibleTo(null))),
        ]);
    }
}
