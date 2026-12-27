<?php

namespace Tests\Feature\Tracks;

use App\Courses\Course;
use App\Courses\CoursePlace;
use App\Enums\ActivityType;
use App\Enums\StopKind;
use App\Models\Itinerary;
use App\Models\ItineraryStop;
use App\Models\Track;
use App\Models\User;
use App\Tracks\Parsers\FitParser;
use App\Tracks\Parsers\GpxParser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Ficheiros para seguir num aparelho: a linha e os sítios, em GPX e FIT.
 */
class CourseTest extends TestCase
{
    use RefreshDatabase;

    /** ~11 km para norte, em -8.6. */
    private function northbound(array $attributes = [], float $from = 41.0): Track
    {
        return Track::factory()->along(array_map(
            fn (int $k) => [-8.6, $from + $k * 0.001, 100.0 + $k],
            range(0, 100),
        ))->create(['name' => 'Geira', 'min_elevation_m' => 100, 'visibility' => 'public', ...$attributes]);
    }

    private function stop(Itinerary $itinerary, ?int $legId, string $name, float $lat, float $lon, StopKind $kind = StopKind::Visit): void
    {
        $stop = new ItineraryStop(['itinerary_track_id' => $legId, 'kind' => $kind, 'name' => $name, 'note' => 'Fecha às 18h']);
        $stop->setLocation($lat, $lon);
        $itinerary->stops()->save($stop);
    }

    public function test_a_track_is_served_as_a_clean_gpx_and_as_a_fit_course(): void
    {
        $track = $this->northbound();

        $gpx = $this->get("/tracks/{$track->id}/percurso.gpx")->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="geira.gpx"');
        $parsed = (new GpxParser)->parse($gpx->getContent());
        $this->assertCount(101, $parsed->points);
        $this->assertStringNotContainsString('<time>', $gpx->getContent());

        $fit = (new FitParser)->parse($this->get("/tracks/{$track->id}/percurso.fit")->assertOk()->getContent());
        $this->assertSame('Geira', $fit->name);
        $this->assertCount(101, $fit->points);
        $this->assertEqualsWithDelta(41.1, $fit->points[100]->lat, 1e-6);
        $this->assertEqualsWithDelta(200.0, $fit->points[100]->elevation, 0.2);
    }

    public function test_a_track_without_elevation_does_not_claim_to_be_at_sea_level(): void
    {
        $track = $this->northbound(['min_elevation_m' => null]);

        $this->assertStringNotContainsString('<ele>', $this->get("/tracks/{$track->id}/percurso.gpx")->getContent());
        $this->assertNull((new FitParser)->parse($this->get("/tracks/{$track->id}/percurso.fit")->getContent())->points[0]->elevation);
    }

    public function test_private_tracks_and_unknown_formats_are_refused(): void
    {
        $track = $this->northbound(['visibility' => 'private']);

        $this->get("/tracks/{$track->id}/percurso.gpx")->assertForbidden();
        $this->actingAs(User::factory()->create())->get("/tracks/{$track->id}/percurso.fit")->assertForbidden();
        $this->actingAs($track->user)->get("/tracks/{$track->id}/percurso.fit")->assertOk();
        $this->get("/tracks/{$track->id}/percurso.kml")->assertNotFound();
    }

    public function test_a_day_carries_its_places_only_for_who_can_see_the_plan(): void
    {
        $itinerary = Itinerary::factory()->create(['name' => 'Geira', 'visibility' => 'public']);
        $one = $itinerary->addLeg($this->northbound(), name: 'Dia um');
        $two = $itinerary->addLeg($this->northbound(from: 41.1), name: 'Dia dois');
        $this->stop($itinerary, $one->id, 'São Sebastião', 41.05, -8.595);
        $this->stop($itinerary, $two->id, 'Café', 41.15, -8.6, StopKind::Eat);
        $this->stop($itinerary, null, 'Fonte perto', 41.02, -8.601);
        $this->stop($itinerary, null, 'Fonte longe', 41.02, -8.5);
        $url = "/rotas/{$itinerary->slug}/tracks/{$one->id}/percurso";

        $this->assertStringNotContainsString('<wpt', $this->get("{$url}.gpx")->assertOk()->getContent());
        $this->assertStringNotContainsString('<wpt', $this->get("/rotas/{$itinerary->slug}/gpx")->assertOk()->getContent());

        $this->actingAs($itinerary->user);
        $xml = simplexml_load_string($this->get("{$url}.gpx")->getContent());
        $this->assertSame(['São Sebastião', 'Fonte perto'], array_map(fn ($w) => (string) $w->name, iterator_to_array($xml->wpt, false)));
        $this->assertSame('-8.5950000', (string) $xml->wpt[0]['lon']);
        $this->assertSame('Fecha às 18h', (string) $xml->wpt[0]->desc);

        $fit = $this->get("{$url}.fit")->getContent();
        $this->assertStringContainsString('São Sebastião', $fit);
        $this->assertStringNotContainsString('Café', $fit);

        // O GPX da rota inteira leva tudo.
        $this->assertSame(4, substr_count($this->get("/rotas/{$itinerary->slug}/gpx")->getContent(), '<wpt'));

        // Uma etapa de outra rota não abre por esta.
        $other = Itinerary::factory()->create(['visibility' => 'public']);
        $this->get("/rotas/{$other->slug}/tracks/{$one->id}/percurso.gpx")->assertNotFound();
    }

    public function test_a_place_is_put_on_the_line_where_one_passes_by_it(): void
    {
        // Só dois pontos, a ~11 km: o sítio fica a meio.
        $course = new Course('Reta', ActivityType::Mtb, [[-8.6, 41.0, 0.0], [-8.6, 41.1, 100.0]], [
            new CoursePlace('Meio', 41.05, -8.595),
            new CoursePlace('Longe', 41.05, -8.5),
        ]);

        $points = $course->points();

        $this->assertCount(3, $points);
        $this->assertSame('Meio', $points[1]['places'][0]->name);
        $this->assertEqualsWithDelta(41.05, $points[1]['lat'], 1e-6);
        $this->assertEqualsWithDelta(50.0, $points[1]['ele'], 0.1);
        $this->assertEqualsWithDelta(5560, $points[1]['distance_m'], 5);
    }
}
