<?php

namespace Tests\Feature\Itineraries;

use App\Models\Itinerary;
use App\Models\ItineraryEntry;
use App\Models\Poi;
use App\Models\PoiCategory;
use App\Models\Track;
use App\Models\User;
use Database\Seeders\PoiCategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ItineraryFeedTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_note_is_added_to_a_track_of_the_itinerary(): void
    {
        $itinerary = Itinerary::factory()->create();
        $leg = $itinerary->addLeg(Track::factory()->create());

        $this->actingAs($itinerary->user)->post(route('itineraries.entries.store', $itinerary), [
            'type' => 'note',
            'title' => 'Lama depois de chover',
            'body' => 'De bicicleta, empurrar uns 300 m.',
            'itinerary_track_id' => $leg->id,
            'lat' => 41.5,
            'lon' => -8.6,
        ])->assertSessionHasNoErrors();

        $entry = ItineraryEntry::query()->withCoordinates()->sole();
        $this->assertSame('note', $entry->type);
        $this->assertSame($leg->id, $entry->itinerary_track_id);
        $this->assertEqualsWithDelta(41.5, (float) $entry->getAttribute('lat'), 1e-9);
        $this->assertEqualsWithDelta(-8.6, (float) $entry->getAttribute('lon'), 1e-9);
    }

    public function test_a_poi_entry_creates_a_pending_community_poi(): void
    {
        $this->seed(PoiCategorySeeder::class);
        $itinerary = Itinerary::factory()->create();
        $water = PoiCategory::where('slug', 'agua')->sole();

        $this->actingAs($itinerary->user)->post(route('itineraries.entries.store', $itinerary), [
            'type' => 'poi',
            'title' => 'Fonte junto à capela',
            'poi_category_id' => $water->id,
            'lat' => 41.77,
            'lon' => -8.58,
        ])->assertSessionHasNoErrors();

        $poi = Poi::sole();
        $this->assertSame('pending', $poi->status);
        $this->assertSame('community', $poi->source);
        $this->assertSame($itinerary->user_id, $poi->user_id);
        $this->assertSame($poi->id, ItineraryEntry::sole()->poi_id);
    }

    public function test_a_poi_needs_a_place_on_the_map_and_a_category(): void
    {
        $itinerary = Itinerary::factory()->create();

        $this->actingAs($itinerary->user)
            ->post(route('itineraries.entries.store', $itinerary), ['type' => 'poi', 'title' => 'Algures'])
            ->assertSessionHasErrors(['lat', 'lon', 'poi_category_id']);
    }

    public function test_photos_are_stored_and_served_to_people_who_can_see_the_itinerary(): void
    {
        Storage::fake('local');
        $itinerary = Itinerary::factory()->private()->create();

        $this->actingAs($itinerary->user)->post(route('itineraries.entries.store', $itinerary), [
            'type' => 'photo',
            'title' => 'Vista do vale do Lima',
            'photo' => UploadedFile::fake()->image('vale.jpg', 800, 600),
        ])->assertSessionHasNoErrors();

        $entry = ItineraryEntry::sole();
        Storage::disk('local')->assertExists($entry->photo_path);

        $this->get(route('itinerary-entries.photo', $entry))->assertOk();

        $this->actingAs(User::factory()->create())
            ->get(route('itinerary-entries.photo', $entry))
            ->assertForbidden();
    }

    public function test_entries_cannot_point_to_a_track_of_another_itinerary(): void
    {
        $itinerary = Itinerary::factory()->create();
        $foreignLeg = Itinerary::factory()->create()->addLeg(Track::factory()->create());

        $this->actingAs($itinerary->user)
            ->post(route('itineraries.entries.store', $itinerary), [
                'type' => 'note',
                'title' => 'Nota',
                'itinerary_track_id' => $foreignLeg->id,
            ])
            ->assertSessionHasErrors('itinerary_track_id');
    }

    public function test_only_the_owner_writes_and_deletes_in_the_feed(): void
    {
        $itinerary = Itinerary::factory()->create();
        $entry = new ItineraryEntry(['type' => 'note', 'title' => 'Nota']);
        $entry->forceFill(['itinerary_id' => $itinerary->id, 'user_id' => $itinerary->user_id])->save();

        $this->actingAs(User::factory()->create());
        $this->post(route('itineraries.entries.store', $itinerary), ['type' => 'note', 'title' => 'Olá'])->assertForbidden();
        $this->delete(route('itinerary-entries.destroy', $entry))->assertForbidden();

        $this->actingAs($itinerary->user)->delete(route('itinerary-entries.destroy', $entry));
        $this->assertModelMissing($entry);
    }
}
