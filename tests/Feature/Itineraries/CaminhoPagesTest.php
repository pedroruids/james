<?php

namespace Tests\Feature\Itineraries;

use App\Enums\TravelMode;
use App\Models\Caminho;
use App\Models\Itinerary;
use App\Models\ItineraryTrack;
use App\Models\Poi;
use App\Models\PoiCategory;
use App\Models\Track;
use App\Models\User;
use App\Routing\BRouter;
use Database\Seeders\PoiCategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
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

    public function test_a_grande_rota_is_in_its_own_group_without_pilgrim_stamps(): void
    {
        $this->seed(PoiCategorySeeder::class);
        $this->caminho()->update(['kind' => 'gr', 'ends_at' => 'D']);
        $this->poi('cafe', 41.05, 'Café');
        $this->poi('carimbo', 41.06, 'Posto de carimbo');

        $this->get(route('caminhos.index'))->assertInertia(fn (Assert $page) => $page
            ->where('caminhos.0.kind', 'gr')
            ->where('caminhos.0.modes.0.compostela_km', null));

        $this->get(route('caminhos.stage', ['teste', 1]))->assertInertia(fn (Assert $page) => $page
            ->has('services', 1)
            ->where('services.0.name', 'Café'));
    }

    public function test_a_route_only_on_foot_opens_for_who_last_chose_the_bike(): void
    {
        $caminho = $this->caminho();
        $caminho->plan(TravelMode::Bike)?->delete();

        $this->withSession(['caminhos.modo' => 'bicicleta'])
            ->get(route('caminhos.show', 'teste'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('mode', 'foot')
                ->has('plan.legs', 3)
                ->has('caminho.modes', 1));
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

    /** Metros de um ponto da linha (latitude) desde o início do plano. */
    private function at(float $lat): float
    {
        return ($lat - 41.0) * 111195;
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function create(array $overrides = []): TestResponse
    {
        return $this->post(route('caminhos.store', 'teste'), [
            'modo' => 'pe', 'start_m' => 0, 'start_name' => 'A',
            'end_m' => $this->at(41.3), 'end_name' => 'Santiago de Compostela', ...$overrides,
        ]);
    }

    public function test_the_start_page_offers_the_places_of_the_caminho(): void
    {
        $this->caminho();

        $this->get(route('caminhos.start', 'teste'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get(route('caminhos.start', 'teste'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('caminhos/start')
                ->where('canLink', false)
                ->has('places', 4)
                ->where('places.0.name', 'A')
                ->where('places.1.name', 'B')
                ->where('places.1.distance_m', fn ($m) => abs($m - $this->at(41.1)) < 1)
                ->where('places.3.name', 'D'));
    }

    public function test_starting_at_the_end_of_a_stage_reuses_the_official_tracks(): void
    {
        $caminho = $this->caminho();
        $user = User::factory()->create();
        $official = $caminho->plan(TravelMode::Foot)?->legs()->pluck('track_id')->all();

        $response = $this->actingAs($user)->create(['start_m' => $this->at(41.1), 'start_name' => 'B', 'starts_on' => '2027-05-01']);

        $copy = $user->itineraries()->sole();
        $response->assertRedirect(route('itineraries.plan', $copy));
        $this->assertSame('Caminho de Teste desde B', $copy->name);
        $this->assertSame('private', $copy->visibility->value);
        $this->assertNull($copy->caminho_id);
        $this->assertSame('2027-05-01', $copy->starts_on?->toDateString());
        $this->assertSame(['B → C', 'C → D'], $copy->legs()->pluck('name')->all());
        $this->assertSame([1, 2], $copy->legs()->pluck('day')->all());
        $this->assertSame(array_slice((array) $official, 1), $copy->legs()->pluck('track_id')->all());

        $this->get(route('itineraries.edit', $copy))->assertOk();
        $this->assertStringContainsString(
            'openstreetmap.org/copyright',
            (string) $this->get(route('itineraries.download', $copy))->assertOk()->getContent(),
        );

        $this->create(['modo' => 'cavalo'])->assertSessionHasErrors('modo');
        $this->create(['start_m' => 20000, 'end_m' => 10000])->assertSessionHasErrors('end_m');
    }

    public function test_starting_and_ending_in_the_middle_of_stages_cuts_them(): void
    {
        Storage::fake(config('james.tracks_disk'));
        $this->caminho();
        $user = User::factory()->create();

        // ~33 km ao todo; cada etapa tem ~11 km (2,5 h).
        $this->actingAs($user)->create([
            'start_m' => $this->at(41.05), 'start_name' => 'Meio', 'end_m' => $this->at(41.25), 'end_name' => 'Aldeia',
        ])->assertSessionHasNoErrors();

        $copy = $user->itineraries()->sole();
        $this->assertSame('Caminho de Teste desde Meio até Aldeia', $copy->name);
        // Os bocados que sobram são curtos: juntam-se ao dia do lado.
        $this->assertSame(['Meio → Aldeia'], $copy->legs()->pluck('name')->all());
        $this->assertEqualsWithDelta($this->at(41.2), $copy->legs()->firstOrFail()->track->distance_m, 20);
    }

    public function test_the_days_can_be_chosen(): void
    {
        Storage::fake(config('james.tracks_disk'));
        $this->caminho();
        $user = User::factory()->create();

        $this->actingAs($user)->create(['start_m' => $this->at(41.05), 'start_name' => 'Meio', 'days' => 5])->assertSessionHasNoErrors();

        $legs = $user->itineraries()->sole()->legs()->with('track')->get();
        $this->assertCount(5, $legs);
        $this->assertEqualsWithDelta($this->at(41.25), $legs->sum('track.distance_m'), 30);
        $this->assertLessThan(2500, $legs->max('track.distance_m') - $legs->min('track.distance_m'));

        $this->create(['days' => 1])->assertSessionHasNoErrors();
        $this->assertSame(1, $user->itineraries()->latest('id')->firstOrFail()->legs()->count());
    }

    public function test_starting_away_from_the_caminho_adds_the_way_there(): void
    {
        Storage::fake(config('james.tracks_disk'));
        config(['services.brouter.url' => 'http://brouter.test']);
        app()->forgetInstance(BRouter::class);
        // ~10 km para oeste, até à linha.
        Http::fake(['brouter.test/*' => Http::response(['features' => [['geometry' => ['coordinates' => [
            [-8.48, 41.15, 80], [-8.55, 41.15, 60], [-8.6, 41.15, 30],
        ]]]]])]);
        $caminho = $this->caminho();
        $plan = $caminho->plan(TravelMode::Foot);
        $this->assertNotNull($plan);
        $user = User::factory()->create();
        $link = ['name' => 'Famalicão', 'from' => ['lat' => 41.15, 'lon' => -8.48], 'to' => ['lat' => 41.15, 'lon' => -8.6]];

        $this->actingAs($user)
            ->getJson(route('caminhos.link', ['teste', 'from' => $link['from'], 'to' => $link['to']]))
            ->assertOk()->assertJsonCount(3, 'coordinates');

        $this->create(['start_m' => $this->at(41.15), 'start_name' => 'Entrada', 'link' => $link])->assertSessionHasNoErrors();

        $copy = $user->itineraries()->sole();
        $legs = $copy->legs()->with('track.segments')->get();
        $this->assertSame('Caminho de Teste desde Famalicão', $copy->name);
        // A ligação e o resto da etapa cabem num dia; a última etapa é a oficial.
        $this->assertSame(['Famalicão → C', 'C → D'], $legs->pluck('name')->all());
        $this->assertEqualsWithDelta(10050 + $this->at(41.05), $legs[0]->track->distance_m, 60);
        $this->assertSame(['drawn', 'reused'], $legs[0]->track->segments->pluck('kind')->all());
        $this->assertSame($plan->legs()->get()->last()?->track_id, $legs[1]->track_id);
    }

    public function test_without_routing_the_way_there_is_refused(): void
    {
        $this->caminho();

        $this->actingAs(User::factory()->create())
            ->getJson(route('caminhos.link', ['teste', 'from' => ['lat' => 41, 'lon' => -8.5], 'to' => ['lat' => 41, 'lon' => -8.6]]))
            ->assertUnprocessable()->assertJsonPath('message', 'O encaixe nos caminhos não está configurado.');
        $this->create(['link' => ['name' => 'Longe', 'from' => ['lat' => 41, 'lon' => -8.5], 'to' => ['lat' => 41, 'lon' => -8.6]]])
            ->assertSessionHasErrors('link');
    }

    public function test_variants_come_only_with_the_part_they_belong_to(): void
    {
        Storage::fake(config('james.tracks_disk'));
        $caminho = $this->caminho();
        $plan = $caminho->plan(TravelMode::Bike);
        $this->assertNotNull($plan);
        // Desvio entre 41,05 e 41,10 na única etapa de bicicleta.
        $detour = Track::factory()->along([[-8.6, 41.05, 10.0], [-8.61, 41.07, 10.0], [-8.6, 41.1, 10.0]])->create();
        $plan->addLeg($detour, ItineraryTrack::KIND_OPTIONAL, $plan->stages()->sole(), 'Desvio');
        $user = User::factory()->create();

        $this->actingAs($user)->create(['modo' => 'bicicleta', 'start_m' => $this->at(41.02), 'start_name' => 'X']);
        $this->assertSame(1, $user->itineraries()->latest('id')->firstOrFail()->optionalTracks()->count());

        $this->create(['modo' => 'bicicleta', 'start_m' => $this->at(41.08), 'start_name' => 'X']);
        $this->assertSame(0, $user->itineraries()->latest('id')->firstOrFail()->optionalTracks()->count());
    }

    public function test_merging_stages_of_a_copy_leaves_the_official_plan_alone(): void
    {
        $caminho = $this->caminho();
        $user = User::factory()->create();
        $this->actingAs($user)->create();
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

    public function test_an_electric_bike_goes_with_the_copy_of_a_bike_plan(): void
    {
        $this->caminho();
        Itinerary::query()->where('mode', 'bike')->update(['activity_type' => 'gravel']);
        $user = User::factory()->create();
        $ebike = ['battery_wh' => 750, 'assist' => 'turbo'];

        $this->actingAs($user)->create(['modo' => 'bicicleta', 'ebike' => $ebike])->assertSessionHasNoErrors();
        $this->create(['ebike' => $ebike])->assertSessionHasNoErrors();

        $this->assertSame([750, null], $user->itineraries()->orderBy('id')->pluck('battery_wh')->all());
        $this->get(route('caminhos.start', 'teste'))
            ->assertInertia(fn (Assert $page) => $page->where('lastEbike', $ebike));
    }
}
