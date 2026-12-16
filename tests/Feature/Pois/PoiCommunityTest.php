<?php

namespace Tests\Feature\Pois;

use App\Models\Itinerary;
use App\Models\Poi;
use App\Models\PoiCategory;
use App\Models\User;
use Database\Seeders\PoiCategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PoiCommunityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PoiCategorySeeder::class);
    }

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    private function category(string $slug = 'agua'): PoiCategory
    {
        return PoiCategory::query()->where('slug', $slug)->sole();
    }

    /**
     * @return array<string, mixed>
     */
    private function proposal(array $overrides = []): array
    {
        return [
            'poi_category_id' => $this->category()->id,
            'name' => 'Fonte da Lapa',
            'description' => 'Água boa, à sombra.',
            'lat' => 41.3,
            'lon' => -8.6,
            ...$overrides,
        ];
    }

    public function test_a_user_proposes_a_poi_that_waits_for_moderation(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('pois.store'), $this->proposal());

        $poi = Poi::query()->withCoordinates()->sole();
        $response->assertRedirect(route('pois.show', $poi->id));
        $this->assertSame(Poi::STATUS_PENDING, $poi->status);
        $this->assertSame(Poi::SOURCE_COMMUNITY, $poi->source);
        $this->assertSame($user->id, $poi->user_id);
        $this->assertEqualsWithDelta(41.3, (float) $poi->getAttribute('lat'), 1e-6);

        // Pendente: não aparece na API pública nem a outros, mas o autor vê-o.
        $this->getJson(route('api.pois.index', ['bbox' => '-9,41,-8,42']))->assertJsonCount(0, 'features');
        $this->get(route('pois.show', $poi->id))->assertOk();
        $this->actingAs(User::factory()->create())->get(route('pois.show', $poi->id))->assertForbidden();
        auth()->logout();
        $this->get(route('pois.show', $poi->id))->assertForbidden();
    }

    public function test_pois_from_the_admin_are_approved_straight_away(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('pois.store'), $this->proposal())->assertSessionHasNoErrors();

        $poi = Poi::query()->sole();
        $this->assertSame(Poi::STATUS_APPROVED, $poi->status);
        $this->assertSame(Poi::SOURCE_ADMIN, $poi->source);
        $this->assertSame($admin->id, $poi->reviewed_by);
    }

    public function test_proposals_need_a_place_on_the_map_and_valid_fields(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('pois.store'), $this->proposal(['lat' => null, 'lon' => null, 'website' => 'não é url', 'poi_category_id' => 999]))
            ->assertSessionHasErrors(['lat', 'lon', 'website', 'poi_category_id']);

        $this->assertSame(0, Poi::query()->count());
    }

    public function test_the_admin_approves_or_rejects_pending_pois(): void
    {
        $admin = $this->admin();
        $approve = Poi::factory()->pending()->create();
        $reject = Poi::factory()->pending()->create();

        $this->actingAs($admin)->get(route('admin.pois.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('admin/pois')->has('pending', 2));

        $this->patch(route('admin.pois.update', $approve), ['status' => 'approved'])->assertSessionHasNoErrors();
        $this->patch(route('admin.pois.update', $reject), ['status' => 'rejected', 'note' => 'Já existe.'])->assertSessionHasNoErrors();

        $this->assertSame(Poi::STATUS_APPROVED, $approve->fresh()?->status);
        $this->assertSame($admin->id, $approve->fresh()?->reviewed_by);
        $this->assertSame('Já existe.', $reject->fresh()?->review_note);
        $this->assertSame(Poi::STATUS_REJECTED, $reject->fresh()?->status);
    }

    public function test_only_the_admin_can_moderate(): void
    {
        $user = User::factory()->create();
        $poi = Poi::factory()->pending()->create(['user_id' => $user->id]);

        $this->actingAs($user)->get(route('admin.pois.index'))->assertForbidden();
        $this->patch(route('admin.pois.update', $poi), ['status' => 'approved'])->assertForbidden();
        $this->assertSame(Poi::STATUS_PENDING, $poi->fresh()?->status);
    }

    public function test_the_moderation_queue_flags_possible_duplicates(): void
    {
        $existing = Poi::factory()->at(41.3, -8.6)->create(['name' => 'Albergue de Vilarinho']);
        Poi::factory()->pending()->at(41.3003, -8.6)->create(); // ~33 m

        $this->actingAs($this->admin())->get(route('admin.pois.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('pending.0.duplicates.0.id', $existing->id)
                ->where('pending.0.duplicates.0.name', 'Albergue de Vilarinho'));
    }

    public function test_the_map_shows_approved_pois_and_my_own_proposals(): void
    {
        $user = User::factory()->create();
        $approved = Poi::factory()->at(41.3, -8.6)->create();
        $mine = Poi::factory()->pending()->at(41.31, -8.6)->create(['user_id' => $user->id]);
        Poi::factory()->pending()->at(41.32, -8.6)->create();
        Poi::factory()->at(41.33, -8.6)->create(['status' => Poi::STATUS_REJECTED]);

        $ids = fn () => collect($this->getJson(route('pois.map', ['bbox' => '-9,41,-8,42']))->json('features'))
            ->pluck('id')->sort()->values()->all();

        $this->assertSame([$approved->id], $ids());
        $this->actingAs($user);
        $this->assertSame([$approved->id, $mine->id], $ids());
    }

    public function test_the_poi_page_shows_details_and_ratings(): void
    {
        $poi = Poi::factory()->create(['name' => 'Albergue de São Pedro de Rates']);
        $poi->ratings()->make(['stars' => 4])->forceFill(['user_id' => User::factory()->create()->id])->save();

        $this->get(route('pois.show', $poi->id))
            ->assertInertia(fn (Assert $page) => $page
                ->component('pois/show')
                ->where('poi.name', 'Albergue de São Pedro de Rates')
                ->where('ratings.count', 1)
                ->where('ratings.average', 4)
                ->where('can.rate', false));
    }

    public function test_users_rate_pois_once_and_can_change_their_rating(): void
    {
        $poi = Poi::factory()->create();
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->post(route('pois.rating.store', $poi), ['stars' => 5, 'comment' => 'Muito limpo'])->assertSessionHasNoErrors();
        $this->post(route('pois.rating.store', $poi), ['stars' => 3])->assertSessionHasNoErrors();

        $this->assertSame(1, $poi->ratings()->count());
        $this->assertSame(3, $poi->ratings()->sole()->stars);
        $this->assertSame('poi', $poi->ratings()->sole()->rateable_type);

        $this->post(route('pois.rating.store', $poi), ['stars' => 6])->assertSessionHasErrors('stars');

        $this->delete(route('pois.rating.destroy', $poi));
        $this->assertSame(0, $poi->ratings()->count());
    }

    public function test_pending_pois_and_own_pois_cannot_be_rated(): void
    {
        $user = User::factory()->create();
        $pending = Poi::factory()->pending()->create();
        $own = Poi::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)->post(route('pois.rating.store', $pending), ['stars' => 5])->assertForbidden();
        $this->post(route('pois.rating.store', $own), ['stars' => 5])->assertForbidden();
    }

    public function test_itineraries_can_be_rated_by_others_but_not_by_the_owner(): void
    {
        $itinerary = Itinerary::factory()->create();
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('itineraries.rating.store', $itinerary), ['stars' => 4, 'comment' => 'Bem marcado'])
            ->assertSessionHasNoErrors();
        $this->actingAs($itinerary->user)->post(route('itineraries.rating.store', $itinerary), ['stars' => 5])
            ->assertForbidden();

        $this->get(route('itineraries.show', $itinerary))
            ->assertInertia(fn (Assert $page) => $page
                ->where('ratings.count', 1)
                ->where('ratings.recent.0.comment', 'Bem marcado')
                ->where('canRate', false));
    }

    public function test_proposers_can_withdraw_pending_pois_but_not_approved_ones(): void
    {
        $user = User::factory()->create();
        $pending = Poi::factory()->pending()->create(['user_id' => $user->id]);
        $approved = Poi::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)->delete(route('pois.destroy', $pending))->assertRedirect(route('pois.create'));
        $this->delete(route('pois.destroy', $approved))->assertForbidden();

        $this->assertNull($pending->fresh());
        $this->assertNotNull($approved->fresh());
    }

    public function test_the_admin_command_grants_moderation(): void
    {
        $user = User::factory()->create(['email' => 'pedro@example.com']);

        $this->artisan('james:admin', ['email' => 'pedro@example.com'])->assertSuccessful();
        $this->assertTrue($user->fresh()?->is_admin);

        $this->artisan('james:admin', ['email' => 'pedro@example.com', '--remove' => true])->assertSuccessful();
        $this->assertFalse($user->fresh()?->is_admin);

        $this->artisan('james:admin', ['email' => 'ninguem@example.com'])->assertFailed();
    }
}
