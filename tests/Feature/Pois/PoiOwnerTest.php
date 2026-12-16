<?php

namespace Tests\Feature\Pois;

use App\Models\Itinerary;
use App\Models\Poi;
use App\Models\PoiClaim;
use App\Models\Track;
use App\Models\User;
use App\Osm\OsmFeature;
use App\Pois\OsmPoiImporter;
use Database\Seeders\PoiCategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PoiOwnerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PoiCategorySeeder::class);
    }

    private function claim(User $user, Poi $poi, string $message = 'Sou a responsável pelo albergue desde 2019.'): TestResponse
    {
        return $this->actingAs($user)->post(route('pois.claim', $poi), ['message' => $message]);
    }

    public function test_someone_can_ask_to_manage_an_approved_listing(): void
    {
        $poi = Poi::factory()->create();
        $user = User::factory()->create();

        $this->claim($user, $poi)->assertRedirect(route('pois.show', $poi->id));

        $claim = PoiClaim::query()->sole();
        $this->assertSame($user->id, $claim->user_id);
        $this->assertSame(PoiClaim::STATUS_PENDING, $claim->status);

        // Um pedido à espera de cada vez; e a página mostra-o.
        $this->claim($user, $poi)->assertForbidden();
        $this->actingAs($user)->get(route('pois.show', $poi->id))
            ->assertInertia(fn (Assert $page) => $page
                ->where('can.claim', false)
                ->where('can.update', false)
                ->where('myClaim.status', 'pending'));

        $this->claim(User::factory()->create(), $poi, 'curto')->assertSessionHasErrors('message');
        $this->claim(User::factory()->create(), Poi::factory()->pending()->create())->assertForbidden();
        auth()->logout();
        $this->post(route('pois.claim', $poi), ['message' => str_repeat('a', 30)])->assertRedirect(route('login'));
    }

    public function test_the_admin_hands_the_listing_to_one_claimant(): void
    {
        $poi = Poi::factory()->create();
        $ana = User::factory()->create();
        $rui = User::factory()->create();
        $this->claim($ana, $poi);
        $this->claim($rui, $poi);
        [$anaClaim, $ruiClaim] = PoiClaim::query()->orderBy('id')->get()->all();

        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin)->get(route('admin.pois.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('claims', 2)
                ->where('claims.0.user.name', $ana->name)
                ->where('moderation.pendingClaims', 2));

        $this->actingAs($ana)->patch(route('admin.claims.update', $anaClaim), ['status' => 'approved'])->assertForbidden();
        $this->actingAs($admin)->patch(route('admin.claims.update', $anaClaim), ['status' => 'approved'])->assertRedirect();

        $this->assertSame($ana->id, $poi->fresh()?->owner_id);
        $this->assertSame(PoiClaim::STATUS_REJECTED, $ruiClaim->fresh()?->status);
        $this->assertSame($admin->id, $anaClaim->fresh()?->reviewed_by);

        // Com dono, já ninguém pede; e o dono não avalia o próprio sítio.
        $this->claim(User::factory()->create(), $poi)->assertForbidden();
        $this->actingAs($ana)->get(route('pois.show', $poi->id))
            ->assertInertia(fn (Assert $page) => $page
                ->where('poi.managed', true)
                ->where('can.update', true)
                ->where('can.rate', false));
    }

    public function test_the_owner_edits_the_listing(): void
    {
        $owner = User::factory()->create();
        $poi = Poi::factory()->create();
        $poi->forceFill(['owner_id' => $owner->id])->save();
        $data = [
            'name' => 'Albergue São Miguel',
            'description' => '20 camas, cozinha e lavandaria.',
            'address' => 'Rua do Caminho 1',
            'website' => 'https://albergue.example.pt',
            'phone' => '+351 252 000 000',
            'opening_hours' => "Abre às 14h\nmarço a outubro",
            'stamps' => true,
        ];

        $this->actingAs($owner)->get(route('pois.edit', $poi))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('pois/edit')->where('poi.id', $poi->id));
        $this->actingAs($owner)->patch(route('pois.update', $poi), $data)->assertRedirect(route('pois.show', $poi->id));

        $poi->refresh();
        $this->assertSame('Albergue São Miguel', $poi->name);
        $this->assertSame("Abre às 14h\nmarço a outubro", $poi->opening_hours);
        $this->assertTrue($poi->stamps);

        $this->actingAs($owner)->patch(route('pois.update', $poi), [...$data, 'website' => 'albergue'])->assertSessionHasErrors('website');
        $this->actingAs(User::factory()->create())->patch(route('pois.update', $poi), $data)->assertForbidden();
        $this->actingAs(User::factory()->create())->get(route('pois.edit', $poi))->assertForbidden();
        $this->actingAs(User::factory()->create(['is_admin' => true]))->patch(route('pois.update', $poi), [...$data, 'name' => 'Pelo admin'])->assertRedirect();
        $this->assertSame('Pelo admin', $poi->fresh()?->name);
    }

    public function test_reimporting_from_osm_keeps_the_owner_changes(): void
    {
        $itinerary = Itinerary::factory()->create();
        $itinerary->addLeg(Track::factory()->along([[-8.6, 41.00, 10.0], [-8.6, 41.02, 20.0]])->create());
        $xml = '<osm><node id="1" lat="41.005" lon="-8.6005"><tag k="tourism" v="hostel"/><tag k="name" v="Albergue OSM"/><tag k="opening_hours" v="Mo-Su 14:00-22:00"/></node></osm>';
        $importer = app(OsmPoiImporter::class);

        $importer->import(OsmFeature::fromXml($xml), $itinerary);
        $poi = Poi::query()->sole();
        $this->assertSame('Mo-Su 14:00-22:00', $poi->opening_hours);

        $poi->forceFill(['owner_id' => User::factory()->create()->id, 'name' => 'Nome do dono'])->save();
        $importer->import(OsmFeature::fromXml($xml), $itinerary);

        $this->assertSame('Nome do dono', $poi->fresh()?->name);
    }
}
