<?php

namespace App\Http\Controllers;

use App\Enums\TravelMode;
use App\Itineraries\CaminhoPresenter;
use App\Itineraries\Ebike;
use App\Itineraries\ItineraryPresenter;
use App\Itineraries\PlanCopier;
use App\Itineraries\PlanSpan;
use App\Itineraries\RouteExtender;
use App\Itineraries\StageAdjuster;
use App\Itineraries\StagePlanner;
use App\Models\Caminho;
use App\Models\Itinerary;
use App\Models\ItineraryTrack;
use App\Routing\BRouter;
use App\Routing\RoutingException;
use App\Tracks\TrackParseException;
use App\Weather\Climates;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Caminhos de Santiago e Grandes Rotas: lista, página de cada um, etapas e "Fazer este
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

    public function show(Request $request, Caminho $caminho, Climates $climates): Response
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
            // O tempo habitual em cada mês; vazio enquanto não se calcula.
            'climate' => $climates->of($plan, $caminho),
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
            'services' => $this->caminhos->services($caminho, $leg, $mode),
        ]);
    }

    /**
     * Fazer este Caminho (ou esta rota): onde começar e acabar (em qualquer ponto, ou fora do
     * Caminho), em quantos dias e quando. Exige conta, porque cria uma rota.
     */
    public function start(Request $request, Caminho $caminho, StageAdjuster $adjuster, RouteExtender $extender, BRouter $router): Response
    {
        [$mode, $plan] = $this->plan($request, $caminho);
        $line = $adjuster->line($plan);
        $current = $adjuster->current($line);

        return Inertia::render('caminhos/start', [
            'caminho' => $this->caminhos->summary($caminho),
            'mode' => $mode->value,
            'samples' => $line->profile->sampled(StagePlanner::MAX_SAMPLES),
            // As localidades onde acabam as etapas, com o início e o fim.
            'places' => [
                ['name' => $current['start'], 'distance_m' => 0],
                ...array_map(fn (array $c) => ['name' => $c['name'], 'distance_m' => $c['distance_m']], $current['cuts']),
                ['name' => $current['end'], 'distance_m' => round($line->profile->distanceM(), 1)],
            ],
            // Para onde se pode continuar depois do fim (de Santiago para Finisterra).
            'beyond' => array_map(
                fn (array $o) => [
                    ...Arr::only($o, ['key', 'name', 'caminho', 'distance_m', 'stages', 'lat', 'lon']),
                    'line' => $extender->outline($o),
                ],
                $extender->beyond($plan),
            ),
            'dailyMinutes' => $mode->dailyMinutes(),
            'canLink' => $router->available(),
            'maxDays' => StagePlanner::MAX_DAYS,
            'lastEbike' => Ebike::lastOf($request->user()),
        ]);
    }

    /**
     * GET caminhos/{caminho}/ligacao: caminho a pé ou de bicicleta de um ponto
     * qualquer até à entrada no Caminho, para mostrar antes de criar a rota.
     */
    public function link(Request $request, Caminho $caminho, BRouter $router): JsonResponse
    {
        [$mode] = $this->plan($request, $caminho);
        $data = $request->validate([
            'from' => ['required', 'array:lat,lon'],
            'to' => ['required', 'array:lat,lon'],
            ...$this->pointRules('from'),
            ...$this->pointRules('to'),
        ]);

        try {
            $line = $this->route($router, $mode, $data['from'], $data['to']);
        } catch (RoutingException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['coordinates' => $line]);
    }

    public function store(Request $request, Caminho $caminho, PlanCopier $copier, RouteExtender $extender, BRouter $router): RedirectResponse
    {
        $data = $request->validate([
            'modo' => ['required', Rule::in(array_map(fn (TravelMode $m) => $m->param(), TravelMode::cases()))],
            // Metros desde o início do plano oficial.
            'start_m' => ['required', 'numeric', 'min:0'],
            'start_name' => ['required', 'string', 'max:'.StagePlanner::MAX_NAME],
            'end_m' => ['required', 'numeric', 'gt:start_m'],
            'end_name' => ['required', 'string', 'max:'.StagePlanner::MAX_NAME],
            // Partida fora do Caminho, para juntar a ligação até lá.
            'link' => ['nullable', 'array:name,from,to'],
            'link.name' => ['required_with:link', 'string', 'max:'.StagePlanner::MAX_NAME],
            'link.from' => ['required_with:link', 'array:lat,lon'],
            'link.to' => ['required_with:link', 'array:lat,lon'],
            ...$this->pointRules('link.from', 'required_with:link'),
            ...$this->pointRules('link.to', 'required_with:link'),
            // Continuar por outro Caminho depois do fim deste.
            'beyond' => ['nullable', 'string', 'max:100'],
            'days' => ['nullable', 'integer', 'min:1', 'max:'.StagePlanner::MAX_DAYS],
            'starts_on' => ['nullable', 'date_format:Y-m-d'],
            ...Ebike::rules(),
        ], ['end_m.gt' => 'Escolhe um fim que fique depois do início.'], [
            'modo' => 'modo', 'start_m' => 'início', 'start_name' => 'início', 'end_m' => 'fim', 'end_name' => 'fim',
            'days' => 'dias', 'starts_on' => 'data de início', ...Ebike::attributes(),
        ]);

        [$mode, $plan] = $this->plan($request, $caminho);
        $link = $data['link'] ?? null;
        $beyond = isset($data['beyond'])
            ? collect($extender->beyond($plan))->firstWhere('key', $data['beyond'])
                ?? throw ValidationException::withMessages(['end_m' => 'Já não dá para continuar até aí. Escolhe outro fim.'])
            : null;

        try {
            $itinerary = DB::transaction(function () use ($request, $caminho, $plan, $copier, $extender, $router, $mode, $data, $link, $beyond) {
                $copy = $copier->copy(
                    $request->user(),
                    $plan,
                    $this->name($caminho, $link['name'] ?? $data['start_name'], $beyond['name'] ?? $data['end_name']),
                    new PlanSpan(
                        from: (float) $data['start_m'],
                        to: (float) $data['end_m'],
                        fromName: $data['start_name'],
                        toName: $data['end_name'],
                        link: $link === null ? [] : $this->route($router, $mode, $link['from'], $link['to']),
                        linkFromName: $link['name'] ?? null,
                    ),
                    isset($data['starts_on']) ? Carbon::parse($data['starts_on']) : null,
                    isset($data['days']) ? (int) $data['days'] : null,
                );

                Ebike::save($copy, $data['ebike'] ?? null);

                if ($beyond !== null) {
                    $extender->extend($request->user(), $copy, RouteExtender::AFTER, $beyond['key']);
                }

                return $copy;
            });
        } catch (RoutingException $e) {
            throw ValidationException::withMessages(['link' => $e->getMessage()]);
        } catch (TrackParseException $e) {
            throw ValidationException::withMessages(['end_m' => $e->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Rota criada. Agora escolhe onde dormir, comer e o que visitar.']);

        return to_route('itineraries.plan', $itinerary);
    }

    /** "Caminho X", ou "Caminho X desde Y até Z" se não for inteiro. */
    private function name(Caminho $caminho, string $start, string $end): string
    {
        $name = $caminho->name;

        if (! str_starts_with($start, $caminho->starts_at)) {
            $name .= " desde {$start}";
        }
        if ($end !== $caminho->ends_at) {
            $name .= " até {$end}";
        }

        return mb_substr($name, 0, 200);
    }

    /**
     * @param  array{lat: float|string, lon: float|string}  $from
     * @param  array{lat: float|string, lon: float|string}  $to
     * @return list<array{0: float, 1: float}>
     *
     * @throws RoutingException
     */
    private function route(BRouter $router, TravelMode $mode, array $from, array $to): array
    {
        $line = $router->route(
            [[(float) $from['lon'], (float) $from['lat']], [(float) $to['lon'], (float) $to['lat']]],
            $mode === TravelMode::Bike ? 'trekking' : 'hiking-mountain',
        );

        return array_map(fn (array $c) => [$c[0], $c[1]], $line);
    }

    /**
     * @return array<string, list<string>>
     */
    private function pointRules(string $field, string $required = 'required'): array
    {
        return [
            "{$field}.lat" => [$required, 'numeric', 'between:-90,90'],
            "{$field}.lon" => [$required, 'numeric', 'between:-180,180'],
        ];
    }

    /**
     * @return array{0: TravelMode, 1: Itinerary}
     */
    private function plan(Request $request, Caminho $caminho): array
    {
        $mode = $this->mode($request);

        $plan = $caminho->plan($mode);
        if ($plan === null) {
            // Há Grandes Rotas só a pé: vale o modo que existe.
            $plan = $caminho->plans()->first() ?? abort(404);
            $mode = $plan->mode ?? $mode;
        }

        return [$mode, $plan];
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
