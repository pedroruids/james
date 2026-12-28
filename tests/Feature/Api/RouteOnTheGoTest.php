<?php

namespace Tests\Feature\Api;

use App\Enums\MemberRole;
use App\Enums\StopKind;
use App\Models\Caminho;
use App\Models\Itinerary;
use App\Models\ItineraryEntry;
use App\Models\ItineraryRecording;
use App\Models\ItineraryStop;
use App\Models\ItineraryTrack;
use App\Models\Poi;
use App\Models\PoiCategory;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * Fazer uma rota com a app: o dia de hoje, guardar o que se gravou no dia
 * certo, publicar no feed e escolher onde dormir.
 */
class RouteOnTheGoTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Itinerary $itinerary;

    /** @var list<ItineraryTrack> */
    private array $legs = [];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Carbon::setTestNow('2026-12-28 12:00:00');

        $this->owner = User::factory()->create(['name' => 'Ana']);
        $this->itinerary = Itinerary::factory()->private()->for($this->owner)->create(['name' => 'Costa', 'starts_on' => '2026-12-28']);
        $this->legs = [];
        foreach ([0, 1, 2] as $i) {
            // Três dias seguidos para norte, com ~11 km cada um.
            $this->legs[] = $this->itinerary->addLeg(Track::factory()->private()->for($this->owner)
                ->along([[-8.6, 41.2 + $i / 10, 10], [-8.6, 41.25 + $i / 10, 30], [-8.6, 41.3 + $i / 10, 10]])
                ->create(['name' => 'Etapa '.($i + 1), 'distance_m' => 11000]));
        }
        Sanctum::actingAs($this->owner);
    }

    public function test_a_recording_goes_to_the_day_of_the_route(): void
    {
        $ref = (string) Str::uuid();
        $id = $this->upload($ref, $this->legs[1])->assertCreated()->assertJsonPath('data.visibility', 'private')->json('data.id');
        $this->upload($ref, $this->legs[1])->assertOk()->assertJsonPath('data.id', $id);

        $recording = ItineraryRecording::sole();
        $this->assertSame($this->legs[1]->id, $recording->itinerary_track_id);
        $this->assertSame(0, ItineraryEntry::query()->count());

        $this->getJson('/api/tracks?mine=1&sort=longest')->assertJsonPath('data.0.made_for.day', 2)->assertJsonPath('data.1.made_for', null);
        $this->getJson('/api/tracks')->assertJsonMissingPath('data.0.made_for');
        $this->show()
            ->assertJsonPath('meta.done.0.leg_id', $this->legs[1]->id)
            ->assertJsonPath('meta.done.0.track_ids', [$id]);
    }

    public function test_only_who_does_the_route_saves_a_day_in_it(): void
    {
        $companion = User::factory()->create();
        $viewer = User::factory()->create();
        $this->itinerary->addMember($companion, MemberRole::Companion);
        $this->itinerary->addMember($viewer, MemberRole::Viewer);
        $other = Itinerary::factory()->create()->addLeg(Track::factory()->create());

        $this->upload((string) Str::uuid(), $this->legs[0], $other->id)->assertJsonValidationErrors('leg_id');
        Sanctum::actingAs($viewer);
        $this->upload((string) Str::uuid(), $this->legs[0])->assertJsonValidationErrors('itinerary');
        $this->assertSame(0, ItineraryRecording::query()->count());

        Sanctum::actingAs($companion);
        $this->upload((string) Str::uuid(), $this->legs[0])->assertCreated();
        $this->show()->assertJsonCount(1, 'meta.done');

        // O que cada companheiro faz é com ele: quem acompanha segue o dono.
        Sanctum::actingAs($viewer);
        $this->show()->assertJsonCount(0, 'meta.done');
    }

    public function test_followers_see_the_numbers_but_not_the_track(): void
    {
        $viewer = User::factory()->create();
        $this->itinerary->addMember($viewer, MemberRole::Viewer);
        $this->made(0, 9000);

        Sanctum::actingAs($viewer);
        $this->show()
            ->assertJsonPath('meta.done.0.done', true)
            ->assertJsonPath('meta.done.0.distance_m', 9000)
            ->assertJsonPath('meta.done.0.track_ids', [])
            ->assertJsonPath('meta.members.0.role', 'viewer')
            ->assertJsonMissingPath('meta.members.0.user.email')
            ->assertJsonPath('meta.can_edit', false);

        $this->itinerary->update(['visibility' => 'public']);
        Sanctum::actingAs(User::factory()->create());
        $this->show()->assertJsonPath('meta.done', [])->assertJsonPath('meta.stops', null)->assertJsonPath('meta.members', null);
    }

    public function test_a_gpx_finds_its_day_and_is_linked(): void
    {
        // Dia 2, com um desvio pequeno; e um dia igual numa rota onde só acompanho.
        $track = Track::factory()->private()->for($this->owner)
            ->along([[-8.601, 41.3, 0], [-8.601, 41.35, 0], [-8.601, 41.4, 0]])
            ->create(['distance_m' => 11200, 'started_at' => '2026-12-29 08:00:00']);
        ItineraryEntry::forTrack($track);
        $followed = Itinerary::factory()->create();
        $followed->addLeg($this->legs[1]->track);
        $followed->addMember($this->owner, MemberRole::Viewer);

        $this->getJson("/api/tracks/{$track->id}/matches")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.leg_id', $this->legs[1]->id)
            ->assertJsonPath('data.0.day', 2)
            ->assertJsonPath('data.0.itinerary.activity_type', $this->itinerary->activity_type->value)
            ->assertJsonPath('data.0.same_date', true);

        $link = ['itinerary' => $this->itinerary->slug, 'leg_id' => $this->legs[1]->id];
        $this->putJson("/api/tracks/{$track->id}/itinerary", $link)->assertOk();
        $this->putJson("/api/tracks/{$track->id}/itinerary", [...$link, 'leg_id' => $this->legs[2]->id])->assertOk();
        $this->assertSame($this->legs[2]->id, ItineraryRecording::sole()->itinerary_track_id);
        // Sendo privado, deixa de aparecer solto no meu feed.
        $this->assertSame(0, ItineraryEntry::query()->count());

        $this->deleteJson("/api/tracks/{$track->id}/itinerary")->assertNoContent();
        $this->assertSame(0, ItineraryRecording::query()->count());

        Sanctum::actingAs(User::factory()->create());
        $this->getJson("/api/tracks/{$track->id}/matches")->assertForbidden();
        $this->putJson("/api/tracks/{$track->id}/itinerary", $link)->assertForbidden();
    }

    public function test_explore_can_leave_out_the_official_caminhos(): void
    {
        $caminho = new Caminho;
        $caminho->forceFill([
            'slug' => 'teste', 'name' => 'Caminho de Teste', 'starts_at' => 'Porto', 'ends_at' => 'Santiago', 'summary' => 'Resumo', 'story' => [], 'guide' => [], 'position' => 1,
        ])->save();
        $this->itinerary->forceFill(['caminho_id' => $caminho->id, 'visibility' => 'public'])->save();

        foreach (['itineraries', 'tracks'] as $list) {
            $this->getJson("/api/{$list}")->assertOk()->assertJsonCount($list === 'tracks' ? 3 : 1, 'data');
            $this->getJson("/api/{$list}?caminhos=0")->assertOk()->assertJsonCount(0, 'data');
        }
    }

    public function test_a_track_elsewhere_has_no_day(): void
    {
        $track = Track::factory()->for($this->owner)->along([[-7.9, 40.1, 0], [-7.9, 40.2, 0]])->create();

        $this->getJson("/api/tracks/{$track->id}/matches")->assertOk()->assertExactJson(['data' => []]);
    }

    public function test_home_follows_the_route_day_by_day(): void
    {
        $this->itinerary->stops()->save(new ItineraryStop([
            'itinerary_track_id' => $this->legs[0]->id, 'kind' => StopKind::Sleep, 'name' => 'Albergue de Vila do Conde',
        ]));

        Carbon::setTestNow('2026-12-20 12:00:00');
        $this->getJson('/api/home')
            ->assertJsonPath('data.phase', 'upcoming')
            ->assertJsonPath('data.itinerary.slug', $this->itinerary->slug)
            ->assertJsonPath('data.nights_missing', 1);

        Carbon::setTestNow('2026-12-28 08:00:00');
        $this->getJson('/api/home')
            ->assertJsonPath('data.phase', 'ongoing')
            ->assertJsonPath('data.day', 1)
            ->assertJsonPath('data.sleep', 'Albergue de Vila do Conde')
            ->assertJsonPath('data.done_today', false);

        $this->made(0, 11000);
        $this->getJson('/api/home')->assertJsonPath('data.day', 2)->assertJsonPath('data.done_today', true)->assertJsonPath('data.sleep', null);

        // Um dia de descanso não salta a etapa.
        Carbon::setTestNow('2026-12-30 08:00:00');
        $this->getJson('/api/home')->assertJsonPath('data.day', 2)->assertJsonPath('data.done_today', false);

        $this->made(1, 11000);
        $this->made(2, 11000);
        $this->getJson('/api/home')->assertExactJson(['data' => null]);
    }

    public function test_home_forgets_old_routes_and_falls_back_to_plans_without_a_date(): void
    {
        Carbon::setTestNow('2027-02-01 12:00:00');
        $this->getJson('/api/home')->assertExactJson(['data' => null]);

        $plan = Itinerary::factory()->for($this->owner)->create();
        $plan->addLeg(Track::factory()->create());
        $this->getJson('/api/home')->assertJsonPath('data.phase', 'upcoming')->assertJsonPath('data.itinerary.slug', $plan->slug);

        // Começar conta mais do que a data que se tinha pensado.
        $this->postJson("/api/itineraries/{$plan->slug}/start")->assertOk();
        $this->getJson('/api/home')->assertJsonPath('data.phase', 'ongoing')->assertJsonPath('data.started', true);
    }

    public function test_posting_to_the_feed_from_the_app(): void
    {
        $viewer = User::factory()->create();
        $this->itinerary->addMember($viewer, MemberRole::Viewer);
        $url = "/api/itineraries/{$this->itinerary->slug}/entries";
        $photo = ['type' => 'photo', 'title' => 'Dia 1 feito', 'body' => 'Vento.', 'itinerary_track_id' => $this->legs[0]->id,
            'client_ref' => (string) Str::uuid()];

        $id = $this->post($url, [...$photo, 'photo' => UploadedFile::fake()->image('a.jpg')], ['Accept' => 'application/json'])
            ->assertCreated()->json('data.id');
        $this->post($url, [...$photo, 'photo' => UploadedFile::fake()->image('a.jpg')], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('data.id', $id);
        $this->assertSame(1, $viewer->notifications()->count());
        $this->getJson("/api/entries/{$id}")->assertJsonPath('data.leg_label', 'Dia 1')->assertJsonMissingPath('data.client_ref');

        $category = PoiCategory::query()->create(['slug' => 'agua', 'name' => 'Água', 'group' => 'comer']);
        $this->postJson($url, ['type' => 'poi', 'title' => 'Fonte', 'poi_category_id' => $category->id, 'lat' => 41.2, 'lon' => -8.6])->assertCreated();
        $this->assertSame('pending', Poi::sole()->status);

        Sanctum::actingAs($viewer);
        $this->postJson($url, ['type' => 'note', 'title' => 'Olá'])->assertForbidden();
    }

    public function test_choosing_where_to_sleep(): void
    {
        $poi = Poi::factory()->create(['name' => 'Albergue']);
        $base = "/api/itineraries/{$this->itinerary->slug}";

        $this->getJson("{$base}/legs/{$this->legs[0]->id}/nearby")->assertOk();
        $stop = $this->postJson("{$base}/stops", ['leg_id' => $this->legs[0]->id, 'kind' => 'sleep', 'poi_id' => $poi->id])
            ->assertOk()->assertJsonPath('data.0.name', 'Albergue')->assertJsonPath('data.0.booking', 'todo')->json('data.0.id');
        $this->patchJson("{$base}/stops/{$stop}", ['booking' => 'done'])->assertJsonPath('data.0.booking', 'done');
        $this->show()->assertJsonPath('meta.stops.0.name', 'Albergue');

        $other = Itinerary::factory()->for($this->owner)->create();
        $this->deleteJson("/api/itineraries/{$other->slug}/stops/{$stop}")->assertNotFound();

        $companion = User::factory()->create();
        $this->itinerary->addMember($companion, MemberRole::Companion);
        Sanctum::actingAs($companion);
        $this->deleteJson("{$base}/stops/{$stop}")->assertForbidden();

        Sanctum::actingAs($this->owner);
        $this->deleteJson("{$base}/stops/{$stop}")->assertExactJson(['data' => []]);
    }

    public function test_the_owner_shares_and_changes_who_sees_the_route(): void
    {
        $base = "/api/itineraries/{$this->itinerary->slug}";

        $url = $this->postJson("{$base}/invites", ['role' => 'companion'])->assertOk()->json('data.url');
        $this->assertStringContainsString('/convite/', $url);
        $this->postJson("{$base}/invites", ['role' => 'companion'])->assertJsonPath('data.url', $url);

        $this->patchJson($base, ['visibility' => 'unlisted'])->assertOk()->assertJsonPath('data.visibility', 'unlisted');
        $this->assertStringContainsString('chave=', $this->getJson("{$base}/share")->json('data.url'));

        Sanctum::actingAs(User::factory()->create());
        $this->postJson("{$base}/invites", ['role' => 'companion'])->assertForbidden();
        $this->patchJson($base, ['visibility' => 'public'])->assertForbidden();
        $this->getJson("{$base}/share")->assertForbidden();
    }

    public function test_adding_a_track_to_a_route_and_publishing_it(): void
    {
        $track = Track::factory()->private()->for($this->owner)->create();
        $hidden = Track::factory()->private()->create();
        $url = "/api/itineraries/{$this->itinerary->slug}/legs";

        $this->postJson($url, ['track_id' => $track->id])->assertCreated()->assertJsonPath('data.day', 4);
        $this->postJson($url, ['track_id' => $hidden->id])->assertJsonValidationErrors('track_id');

        $this->patchJson("/api/tracks/{$track->id}", ['visibility' => 'public'])->assertOk()->assertJsonPath('data.visibility', 'public');
        $this->assertSame($track->id, ItineraryEntry::sole()->track_id);
        $this->patchJson("/api/tracks/{$hidden->id}", ['visibility' => 'public'])->assertForbidden();
    }

    public function test_files_for_the_device_and_places_by_name(): void
    {
        $url = "/api/itineraries/{$this->itinerary->slug}/legs/{$this->legs[0]->id}/course";
        $this->get("{$url}.gpx")->assertOk()->assertHeader('Content-Type', 'application/gpx+xml');
        $this->get("{$url}.fit")->assertOk();
        $this->get("/api/tracks/{$this->legs[0]->track_id}/course.gpx")->assertOk();

        Sanctum::actingAs(User::factory()->create());
        $this->getJson("{$url}.gpx")->assertForbidden();
        $this->getJson("/api/tracks/{$this->legs[0]->track_id}/course.gpx")->assertForbidden();

        Poi::factory()->create(['name' => 'Ponte de Lima']);
        Poi::factory()->create(['name' => 'Fonte']);
        $this->getJson('/api/pois?q=ponte')->assertOk()->assertJsonCount(1, 'features');
        $this->getJson('/api/pois?q=p')->assertUnprocessable();
    }

    public function test_the_caminhos_are_open_to_everyone(): void
    {
        $caminho = new Caminho;
        $caminho->forceFill([
            'slug' => 'teste', 'name' => 'Caminho de Teste', 'starts_at' => 'Porto', 'ends_at' => 'Santiago de Compostela',
            'summary' => 'x', 'position' => 1, 'story' => [], 'guide' => [],
        ])->save();
        $plan = Itinerary::factory()->create();
        $plan->forceFill(['caminho_id' => $caminho->id, 'mode' => 'foot'])->save();
        $plan->addLeg(Track::factory()->create());

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/caminhos')->assertOk()
            ->assertJsonPath('data.0.name', 'Caminho de Teste')
            ->assertJsonPath('data.0.modes.0.plan', $plan->slug);
        $this->getJson("/api/itineraries/{$plan->slug}")->assertOk()->assertJsonPath('meta.done', [])
            ->assertJsonPath('meta.caminho.param', 'pe');
        $this->getJson('/api/pois/categories')->assertOk();
    }

    private function made(int $leg, float $distance): void
    {
        $track = Track::factory()->private()->for($this->owner)->create(['distance_m' => $distance, 'started_at' => now()]);
        $recording = new ItineraryRecording(['itinerary_id' => $this->itinerary->id, 'itinerary_track_id' => $this->legs[$leg]->id]);
        $recording->track_id = $track->id;
        $recording->save();
    }

    /**
     * @return TestResponse<Response>
     */
    private function show(): TestResponse
    {
        return $this->getJson("/api/itineraries/{$this->itinerary->slug}")->assertOk();
    }

    /**
     * @return TestResponse<Response>
     */
    private function upload(string $ref, ItineraryTrack $leg, ?int $legId = null): TestResponse
    {
        return $this->post('/api/tracks', [
            'file' => UploadedFile::fake()->createWithContent('g.gpx', (string) file_get_contents(base_path('tests/Fixtures/porto-vilarinho.gpx'))),
            'activity_type' => 'pilgrimage',
            'visibility' => 'private',
            'client_ref' => $ref,
            'itinerary' => $this->itinerary->slug,
            'leg_id' => $legId ?? $leg->id,
        ], ['Accept' => 'application/json']);
    }
}
