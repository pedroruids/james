<?php

namespace Tests\Feature\Itineraries;

use App\Enums\TravelMode;
use App\Itineraries\PlanCopier;
use App\Itineraries\PlanSpan;
use App\Models\Caminho;
use App\Models\Itinerary;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Dois Caminhos seguidos para norte em -8.6, com etapas de ~11 km:
 * A, B, C, Santiago (41.0 a 41.3) e Santiago, Negreira, Fisterra (41.3 a 41.5).
 */
class RouteExtenderTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Itinerary $central;

    private Itinerary $finisterra;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('james.tracks_disk'));
        $this->user = User::factory()->create();
        $this->central = $this->caminho('central', 'Caminho Central', 41.0, ['A', 'B', 'C', 'Santiago']);
        $this->finisterra = $this->caminho('finisterra', 'Caminho de Finisterra', 41.3, ['Santiago', 'Negreira', 'Fisterra']);
        $this->actingAs($this->user);
    }

    /**
     * @param  non-empty-list<string>  $towns
     */
    private function caminho(string $slug, string $name, float $lat, array $towns): Itinerary
    {
        $caminho = new Caminho([
            'name' => $name, 'starts_at' => $towns[0], 'ends_at' => $towns[count($towns) - 1],
            'summary' => 'Resumo.', 'story' => [], 'guide' => [],
        ]);
        $caminho->slug = $slug;
        $caminho->save();

        $plan = Itinerary::factory()->create(['name' => "{$name} a pé", 'activity_type' => 'hiking']);
        $plan->forceFill(['caminho_id' => $caminho->id, 'mode' => TravelMode::Foot])->save();

        for ($i = 0; $i < count($towns) - 1; $i++) {
            $plan->addLeg(
                Track::factory()->along(array_map(
                    fn (int $k) => [-8.6, $lat + ($i * 100 + $k) * 0.001, 100.0],
                    range(0, 100),
                ))->create(['distance_m' => 11119.5]),
                name: "{$towns[$i]} → {$towns[$i + 1]}",
            );
        }

        return $plan;
    }

    private function copy(float $from, ?float $to = null, string $fromName = 'A', string $toName = 'Santiago', string $name = 'A minha'): Itinerary
    {
        return app(PlanCopier::class)->copy($this->user, $this->central, $name, new PlanSpan($from, $to, $fromName, $toName));
    }

    /**
     * @return list<string|null>
     */
    private function names(Itinerary $itinerary): array
    {
        return array_values($itinerary->stages()->pluck('name')->all());
    }

    /**
     * @return array<string, array{key: string, distance_m: float, stages: int, caminho: string}>
     */
    private function choices(Itinerary $itinerary, string $side): array
    {
        return collect($this->getJson(route('itineraries.extension.index', $itinerary))->assertOk()->json($side))
            ->keyBy('name')->all();
    }

    private function extend(Itinerary $itinerary, string $side, string $town): void
    {
        $this->post(route('itineraries.extension.store', $itinerary), [
            'side' => $side, 'key' => $this->choices($itinerary, $side)[$town]['key'],
        ])->assertSessionHasNoErrors();
    }

    public function test_a_route_that_ends_in_santiago_goes_on_to_fisterra(): void
    {
        $route = $this->copy(0.0);
        $options = $this->choices($route, 'after');
        $this->assertSame(['Negreira', 'Fisterra'], array_keys($options));
        $this->assertSame(2, $options['Fisterra']['stages']);

        $this->extend($route, 'after', 'Fisterra');

        $this->assertSame(
            ['A → B', 'B → C', 'C → Santiago', 'Santiago → Negreira', 'Negreira → Fisterra'],
            $this->names($route),
        );
        $this->assertSame([1, 2, 3, 4, 5], $route->stages()->pluck('day')->all());
        // As etapas inteiras usam os trilhos do Caminho.
        $this->assertSame($this->finisterra->stages()->pluck('track_id')->all(), $route->stages()->pluck('track_id')->slice(3)->values()->all());
        $this->assertSame([], $this->choices($route, 'after'));
    }

    public function test_a_route_cut_near_fisterra_is_completed_through_santiago(): void
    {
        // Como a rota que parava no ponto do Central mais perto de Finisterra.
        $route = $this->copy(22239.0, 28000.0, 'C', 'Perto de Finisterra', 'Caminho Central desde C até Perto de Finisterra');
        $this->assertSame('C → Perto de Finisterra', $this->names($route)[0]);
        $this->assertSame(['Santiago', 'Negreira', 'Fisterra'], array_keys($this->choices($route, 'after')));

        $this->extend($route, 'after', 'Fisterra');

        $this->assertSame(['C → Santiago', 'Santiago → Negreira', 'Negreira → Fisterra'], $this->names($route));
        $this->assertSame('Caminho Central desde C até Fisterra', $route->refresh()->name);
        // O bocado que parava a meio volta a ser a etapa inteira do Caminho.
        $this->assertSame($this->central->stages()->pluck('track_id')->last(), $route->stages()->pluck('track_id')->first());

        $this->delete(route('itineraries.legs.destroy', [$route, $route->stages()->get()[2]]));
        $this->assertSame('Caminho Central desde C até Negreira', $route->refresh()->name);
    }

    public function test_the_last_day_stays_where_one_sleeps(): void
    {
        $route = $this->copy(22239.0, 28000.0, 'C', 'Perto de Finisterra');
        $this->post(route('itineraries.stops.store', $route), [
            'leg_id' => $route->stages()->get()[0]->id, 'kind' => 'sleep', 'name' => 'Casa', 'lat' => 41.2518, 'lon' => -8.6,
        ])->assertSessionHasNoErrors();

        $this->extend($route, 'after', 'Santiago');

        $this->assertSame(['C → km 28,0', 'km 28,0 → Santiago'], $this->names($route));
        $last = $route->stages()->with('track')->get()[1];
        $this->assertEqualsWithDelta(5358, $last->track->distance_m, 60);
    }

    public function test_stages_can_be_added_before_the_start(): void
    {
        $route = $this->copy(22239.0, fromName: 'C');
        $this->assertSame(['C → Santiago'], $this->names($route));

        $this->extend($route, 'before', 'A');

        $this->assertSame(['A → B', 'B → C', 'C → Santiago'], $this->names($route));
        $this->assertSame([1, 2, 3], $route->stages()->pluck('day')->all());
    }

    public function test_the_preview_follows_the_way_through_santiago(): void
    {
        $route = $this->copy(0.0, 28000.0, toName: 'Perto de Finisterra');
        $key = $this->choices($route, 'after')['Fisterra']['key'];

        $line = $this->getJson(route('itineraries.extension.preview', [$route, 'side' => 'after', 'key' => $key]))
            ->assertOk()->json('coordinates');

        $this->assertEqualsWithDelta(41.2518, $line[0][1], 0.001);
        $this->assertEqualsWithDelta(41.5, $line[count($line) - 1][1], 0.001);
    }

    public function test_an_option_is_only_used_once_and_only_by_the_owner(): void
    {
        $route = $this->copy(0.0);
        $data = ['side' => 'after', 'key' => $this->choices($route, 'after')['Fisterra']['key']];

        $this->post(route('itineraries.extension.store', $route), $data)->assertSessionHasNoErrors();
        $this->post(route('itineraries.extension.store', $route), $data)->assertSessionHasErrors('key');
        $this->assertCount(5, $route->stages()->get());

        $this->actingAs(User::factory()->create());
        $this->getJson(route('itineraries.extension.index', $route))->assertForbidden();
        $this->post(route('itineraries.extension.store', $route), $data)->assertForbidden();
    }

    public function test_planning_can_end_beyond_the_end_of_the_caminho(): void
    {
        $key = null;
        $this->get(route('caminhos.start', 'central'))->assertInertia(function (Assert $page) use (&$key) {
            $page->has('beyond', 2)
                ->where('beyond.1.name', 'Fisterra')
                ->where('beyond.1.key', function (string $value) use (&$key) {
                    $key = $value;

                    return true;
                })
                ->has('beyond.1.line');
        });

        $data = [
            'modo' => 'pe', 'start_m' => 11119.5, 'start_name' => 'B', 'end_m' => 33358.5, 'end_name' => 'Santiago', 'beyond' => $key,
        ];
        $this->post(route('caminhos.store', 'central'), $data)->assertSessionHasNoErrors();

        $route = Itinerary::query()->latest('id')->firstOrFail();
        $this->assertSame('Caminho Central desde B até Fisterra', $route->name);
        $this->assertSame(['B → C', 'C → Santiago', 'Santiago → Negreira', 'Negreira → Fisterra'], $this->names($route));

        $this->post(route('caminhos.store', 'central'), [...$data, 'beyond' => '1.2.3'])->assertSessionHasErrors('end_m');
        $this->assertSame(1, Itinerary::query()->where('user_id', $this->user->id)->count());
    }

    public function test_a_stage_can_be_removed(): void
    {
        $route = $this->copy(0.0);

        $this->delete(route('itineraries.legs.destroy', [$route, $route->stages()->get()[2]]))->assertRedirect();

        $this->assertSame(['A → B', 'B → C'], $this->names($route));
        $this->assertSame(['Santiago', 'Negreira', 'Fisterra'], array_keys($this->choices($route, 'after')));
    }
}
