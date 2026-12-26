<?php

namespace Tests\Feature\Itineraries;

use App\Enums\TravelMode;
use App\Models\Caminho;
use App\Models\Itinerary;
use App\Models\Poi;
use App\Models\PoiCategory;
use App\Models\Track;
use App\Models\User;
use Database\Seeders\PoiCategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CaminhoPagesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Caminho para norte em -8.6: três etapas a pé (A, B, C, D) e uma de bicicleta.
     */
    private function caminho(): Caminho
    {
        $caminho = new Caminho([
            'name' => 'Caminho de Teste',
            'starts_at' => 'A',
            'ends_at' => 'Santiago de Compostela',
            'summary' => 'Resumo.',
            'story' => [['title' => 'História', 'body' => 'Texto']],
            'guide' => [
                'foot' => [['title' => 'Botas', 'body' => 'Texto']],
                'bike' => [['title' => 'Travões', 'body' => 'Texto']],
            ],
        ]);
        $caminho->slug = 'teste';
        $caminho->save();

        $this->plan($caminho, TravelMode::Foot, [['A → B', 41.0, 41.1, 60000], ['B → C', 41.1, 41.2, 60000], ['C → D', 41.2, 41.3, 60000]]);
        $this->plan($caminho, TravelMode::Bike, [['A → D', 41.0, 41.3, 180000]]);

        return $caminho;
    }

    /**
     * @param  list<array{0: string, 1: float, 2: float, 3: int}>  $stages
     */
    private function plan(Caminho $caminho, TravelMode $mode, array $stages): void
    {
        $plan = Itinerary::factory()->create(['name' => 'Caminho de Teste '.$mode->label()]);
        $plan->forceFill(['caminho_id' => $caminho->id, 'mode' => $mode])->save();

        foreach ($stages as [$name, $from, $to, $distance]) {
            $track = Track::factory()->along([[-8.6, $from, 10.0], [-8.6, $to, 50.0]])
                ->create(['user_id' => $plan->user_id, 'distance_m' => $distance, 'elevation_gain_m' => 100]);
            $plan->addLeg($track, name: $name);
        }
    }

    private function point(Caminho $caminho, string $kind, string $title, float $lat, ?string $mode = null, float $lon = -8.6): void
    {
        DB::insert(
            'INSERT INTO caminho_points (caminho_id, kind, mode, title, body, location) VALUES (?, ?, ?, ?, ?, ST_SetSRID(ST_MakePoint(?, ?), 4326))',
            [$caminho->id, $kind, $mode, $title, 'Texto', $lon, $lat],
        );
    }

    public function test_the_list_shows_published_and_upcoming_caminhos(): void
    {
        $this->caminho();

        $this->get(route('caminhos.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('caminhos/index')
            ->where('mode', 'foot')
            ->has('caminhos', 1)
            ->where('caminhos.0.modes.0.stages', 3)
            ->where('caminhos.0.modes.1.stages', 1)
            ->where('caminhos.0.modes.0.compostela', true)
            // 180 km de bicicleta ficam abaixo dos 200.
            ->where('caminhos.0.modes.1.compostela', false)
            ->where('upcoming.0.name', 'Variante Espiritual'));
    }

    public function test_a_caminho_that_ends_elsewhere_has_no_compostela(): void
    {
        $this->caminho()->update(['ends_at' => 'Muxía']);

        $this->get(route('caminhos.show', 'teste'))->assertInertia(fn (Assert $page) => $page
            ->where('caminho.modes.0.compostela', false)
            ->where('caminho.modes.0.compostela_km', null));
    }

    public function test_the_mode_changes_the_stages_alerts_and_advice_and_is_remembered(): void
    {
        $caminho = $this->caminho();
        $this->point($caminho, 'alert', 'Só de bicicleta', 41.15, 'bike');
        $this->point($caminho, 'alert', 'Só a pé', 41.15, 'foot');
        $this->point($caminho, 'highlight', 'Igreja', 41.05);
        $this->point($caminho, 'highlight', 'Longe', 41.05, null, -8.5);

        $this->get(route('caminhos.show', 'teste'))->assertInertia(fn (Assert $page) => $page
            ->component('caminhos/show')
            ->has('plan.legs', 3)
            ->has('points', 2)
            ->where('points.0.title', 'Igreja')
            ->where('points.0.day', 1)
            ->where('points.0.at_m', fn ($m) => abs($m - 30000) < 100)
            ->where('points.1.title', 'Só a pé')
            ->where('points.1.day', 2)
            ->where('guide.0.title', 'Botas'));

        $this->get(route('caminhos.show', ['teste', 'modo' => 'bicicleta']))->assertInertia(fn (Assert $page) => $page
            ->where('mode', 'bike')
            ->has('plan.legs', 1)
            ->where('points.1.title', 'Só de bicicleta')
            ->where('guide.0.title', 'Travões'));

        $this->get(route('caminhos.show', 'teste'))->assertInertia(fn (Assert $page) => $page->where('mode', 'bike'));
    }

    public function test_the_stage_page_lists_services_in_order(): void
    {
        $this->seed(PoiCategorySeeder::class);
        $caminho = $this->caminho();
        $this->point($caminho, 'highlight', 'Outra etapa', 41.25);
        $this->poi('albergue', 41.18, 'Segundo');
        $this->poi('cafe', 41.12, 'Primeiro');
        $this->poi('oficina-bicicletas', 41.13, 'Oficina');
        $this->poi('albergue', 41.05, 'Etapa anterior');

        $this->get(route('caminhos.stage', ['teste', 2]))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('caminhos/stage')
            ->where('stage.name', 'B → C')
            ->where('previous', 'A → B')
            ->where('next', 'C → D')
            ->has('points', 0)
            ->has('services', 2)
            ->where('services.0.name', 'Primeiro')
            ->where('services.0.at_m', fn ($m) => abs($m - 12000) < 100)
            ->where('services.1.name', 'Segundo'));

        // As oficinas só contam de bicicleta.
        $this->get(route('caminhos.stage', ['teste', 1, 'modo' => 'bicicleta']))
            ->assertInertia(fn (Assert $page) => $page->has('services', 4));
        $this->get(route('caminhos.stage', ['teste', 9]))->assertNotFound();
    }

    public function test_doing_a_caminho_creates_a_private_copy_from_the_chosen_stage(): void
    {
        $this->caminho();
        $user = User::factory()->create();

        $this->get(route('caminhos.start', 'teste'))->assertRedirect(route('login'));
        $this->actingAs($user)->get(route('caminhos.start', 'teste'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('caminhos/start')->has('stages', 3));

        $this->post(route('caminhos.store', 'teste'), ['modo' => 'pe', 'inicio' => 2, 'starts_on' => '2027-05-01']);

        $copy = $user->itineraries()->sole();
        $this->assertSame('Caminho de Teste desde B', $copy->name);
        $this->assertSame('private', $copy->visibility->value);
        $this->assertNull($copy->caminho_id);
        $this->assertSame('2027-05-01', $copy->starts_on?->toDateString());
        $this->assertSame(['B → C', 'C → D'], $copy->legs()->pluck('name')->all());
        $this->assertSame([1, 2], $copy->legs()->pluck('day')->all());

        $this->get(route('itineraries.edit', $copy))->assertOk();
        $this->assertStringContainsString(
            'openstreetmap.org/copyright',
            (string) $this->get(route('itineraries.download', $copy))->assertOk()->getContent(),
        );

        $this->post(route('caminhos.store', 'teste'), ['modo' => 'cavalo', 'inicio' => 1])->assertSessionHasErrors('modo');
        $this->post(route('caminhos.store', 'teste'), ['modo' => 'pe', 'inicio' => 8])->assertNotFound();
    }

    public function test_merging_stages_of_a_copy_leaves_the_official_plan_alone(): void
    {
        $caminho = $this->caminho();
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('caminhos.store', 'teste'), ['modo' => 'pe', 'inicio' => 1]);
        $copy = $user->itineraries()->sole();

        $this->post(route('itineraries.legs.merge', [$copy, $copy->legs()->firstOrFail()]))->assertSessionHasNoErrors();

        $this->assertSame(2, $copy->legs()->count());
        $this->assertSame(3, $caminho->plan(TravelMode::Foot)?->legs()->count());
    }

    public function test_official_plans_stay_out_of_the_routes_list(): void
    {
        $caminho = $this->caminho();
        $mine = Itinerary::factory()->create();
        $foot = $caminho->plan(TravelMode::Foot);
        $this->assertNotNull($foot);

        $this->get(route('itineraries.index'))->assertInertia(fn (Assert $page) => $page
            ->has('itineraries.data', 1)
            ->where('itineraries.data.0.slug', $mine->slug));
        $this->get(route('itineraries.show', $foot))
            ->assertRedirect(route('caminhos.show', ['caminho' => 'teste', 'modo' => 'pe']));
        $this->actingAs(User::factory()->create())->get(route('itineraries.edit', $foot))->assertForbidden();
    }

    private function poi(string $category, float $lat, string $name): void
    {
        Poi::factory()->create([
            'name' => $name,
            'poi_category_id' => PoiCategory::query()->where('slug', $category)->sole()->id,
            // @phpstan-ignore argument.type
            'location' => DB::raw(sprintf('ST_SetSRID(ST_MakePoint(%F, %F), 4326)', -8.6, $lat)),
        ]);
    }
}
