<?php

namespace App\Http\Controllers;

use App\Enums\TravelMode;
use App\Itineraries\CaminhoPresenter;
use App\Itineraries\ItineraryPresenter;
use App\Itineraries\PlanCopier;
use App\Models\Caminho;
use App\Models\Itinerary;
use App\Models\ItineraryTrack;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Caminhos de Santiago: lista, página de cada um, etapas e "Fazer este
 * Caminho". O modo (a pé ou de bicicleta) vem em `?modo=` e fica lembrado.
 */
class CaminhoController extends Controller
{
    public function __construct(
        private readonly CaminhoPresenter $caminhos,
        private readonly ItineraryPresenter $itineraries,
    ) {}

    public function index(Request $request): Response
    {
        return Inertia::render('caminhos/index', [
            'caminhos' => Caminho::query()->has('plans')->orderBy('position')->get()
                ->map(fn (Caminho $c) => $this->caminhos->summary($c)),
            'upcoming' => require database_path('data/caminhos/em-preparacao.php'),
            'mode' => $this->mode($request)->value,
        ]);
    }

    public function show(Request $request, Caminho $caminho): Response
    {
        [$mode, $plan] = $this->plan($request, $caminho);

        return Inertia::render('caminhos/show', [
            'caminho' => $this->caminhos->summary($caminho),
            'mode' => $mode->value,
            'plan' => [
                'slug' => $plan->slug,
                ...$this->itineraries->stages($plan),
            ],
            'points' => $this->caminhos->points($caminho, $plan),
            'story' => $caminho->story,
            'guide' => $caminho->guide[$mode->value] ?? [],
        ]);
    }

    public function stage(Request $request, Caminho $caminho, int $day): Response
    {
        [$mode, $plan] = $this->plan($request, $caminho);

        /** @var ItineraryTrack $leg */
        $leg = $plan->stages()->where('day', $day)->firstOrFail();
        $legs = $this->itineraries->stages($plan)['legs'];
        $stages = array_values(array_filter($legs, fn (array $l) => $l['kind'] === ItineraryTrack::KIND_STAGE));

        return Inertia::render('caminhos/stage', [
            'caminho' => $this->caminhos->summary($caminho),
            'mode' => $mode->value,
            'stage' => $stages[$day - 1],
            'previous' => $stages[$day - 2]['name'] ?? null,
            'next' => $stages[$day]['name'] ?? null,
            'points' => $this->caminhos->points($caminho, $plan, $leg),
            'services' => $this->caminhos->services($leg, $mode),
        ]);
    }

    /**
     * Escolher início, modo e data. Exige conta, porque cria uma rota.
     */
    public function start(Request $request, Caminho $caminho): Response
    {
        [$mode, $plan] = $this->plan($request, $caminho);

        return Inertia::render('caminhos/start', [
            'caminho' => $this->caminhos->summary($caminho),
            'mode' => $mode->value,
            'stages' => $plan->stages()->with('track:id,distance_m')->get()->map(fn (ItineraryTrack $l) => [
                'day' => $l->day,
                'name' => $l->name,
                'distance_m' => $l->track->distance_m,
            ]),
        ]);
    }

    public function store(Request $request, Caminho $caminho, PlanCopier $copier): RedirectResponse
    {
        $data = $request->validate([
            'modo' => ['required', Rule::in(array_map(fn (TravelMode $m) => $m->param(), TravelMode::cases()))],
            'inicio' => ['required', 'integer', 'min:1'],
            'starts_on' => ['nullable', 'date_format:Y-m-d'],
        ], attributes: ['modo' => 'modo', 'inicio' => 'início', 'starts_on' => 'data de início']);

        [, $plan] = $this->plan($request, $caminho);
        $day = (int) $data['inicio'];
        $first = $plan->stages()->where('day', $day)->firstOrFail();

        $name = $caminho->name;
        if ($day > 1 && $first->name !== null) {
            $name .= ' desde '.explode(' → ', $first->name)[0];
        }

        $itinerary = $copier->copy(
            $request->user(),
            $plan,
            $name,
            $day,
            isset($data['starts_on']) ? Carbon::parse($data['starts_on']) : null,
        );

        return to_route('itineraries.edit', $itinerary);
    }

    /**
     * @return array{0: TravelMode, 1: Itinerary}
     */
    private function plan(Request $request, Caminho $caminho): array
    {
        $mode = $this->mode($request);

        return [$mode, $caminho->plan($mode) ?? abort(404)];
    }

    private function mode(Request $request): TravelMode
    {
        $mode = TravelMode::fromParam($request->input('modo'));

        if ($mode !== null) {
            $request->session()->put('caminhos.modo', $mode->param());
        }

        return $mode ?? TravelMode::fromParam($request->session()->get('caminhos.modo')) ?? TravelMode::Foot;
    }
}
