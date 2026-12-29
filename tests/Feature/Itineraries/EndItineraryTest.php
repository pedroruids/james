<?php

namespace Tests\Feature\Itineraries;

use App\Enums\MemberRole;
use App\Enums\StopKind;
use App\Models\Itinerary;
use App\Models\ItineraryEntry;
use App\Models\ItineraryStop;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class EndItineraryTest extends TestCase
{
    use RefreshDatabase;

    private Itinerary $itinerary;

    private User $owner;

    private User $companion;

    private User $follower;

    protected function setUp(): void
    {
        parent::setUp();

        // Quatro dias a partir de 27 de dezembro: a 29 ainda falta um.
        Carbon::setTestNow('2026-12-29 12:00:00');
        $this->itinerary = Itinerary::factory()->create(['name' => 'Porto a Santiago', 'starts_on' => '2026-12-27']);
        foreach (range(1, 4) as $day) {
            $this->itinerary->addLeg(Track::factory()->create());
        }
        $this->owner = $this->itinerary->user;
        $this->companion = User::factory()->create(['name' => 'Ana']);
        $this->follower = User::factory()->create(['name' => 'Rui']);
        $this->itinerary->addMember($this->companion, MemberRole::Companion);
        $this->itinerary->addMember($this->follower, MemberRole::Viewer);

        foreach ([$this->owner, $this->companion] as $user) {
            $this->actingAs($user)->post(route('itineraries.start', $this->itinerary), ['started_at' => '2026-12-27T08:00:30Z']);
        }
        $this->follower->notifications()->delete();
        $this->companion->notifications()->delete();
        $this->owner->notifications()->delete();
    }

    public function test_the_owner_ends_the_route_early_and_the_guests_are_told(): void
    {
        $this->end($this->owner, '2026-12-29T10:00:00Z', 'O joelho não deixou.')->assertSessionHasNoErrors();

        $entry = $this->itinerary->endOf($this->owner);
        $this->assertSame('2026-12-29T10:00:00+00:00', $entry?->ended_at?->toIso8601String());

        $this->actingAs($this->follower)->get(route('feed'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('entries.data.0.type', 'end')
                ->where('entries.data.0.ended_at', '2026-12-29T10:00:00+00:00')
                ->where('entries.data.0.started_at', null)
                ->where('entries.data.0.body', 'O joelho não deixou.'));

        foreach ([$this->follower, $this->companion] as $guest) {
            $data = $guest->notifications()->sole()->data;
            $this->assertSame('end', $data['kind']);
            $this->assertSame('2026-12-29T10:00:00+00:00', $data['ended_at']);
            $this->assertSame('O joelho não deixou.', $data['excerpt']);
        }
        $this->assertSame(0, $this->owner->notifications()->count());

        // As etapas e o início ficam.
        $this->assertSame(4, $this->itinerary->stages()->count());
        $this->assertNotNull($this->itinerary->startOf($this->owner));
    }

    public function test_it_only_ends_for_who_says_so(): void
    {
        $this->end($this->owner);

        $this->phase($this->owner, 'ended');
        $this->phase($this->companion, 'started');
        $this->actingAs($this->owner)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('next', null));
        $this->actingAs($this->companion)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('next.phase', 'started'));

        $this->get(route('itineraries.show', $this->itinerary))->assertInertia(fn (Assert $page) => $page
            ->where('crew.0.ended_at', '2026-12-29T12:00:00+00:00')
            ->where('crew.1.ended_at', null));

        Sanctum::actingAs($this->owner);
        $this->getJson('/api/home')->assertExactJson(['data' => null]);
        Sanctum::actingAs($this->companion);
        $this->getJson('/api/home')->assertJsonPath('data.phase', 'ongoing');
    }

    public function test_ending_again_corrects_it_and_deleting_the_entry_goes_on(): void
    {
        $this->end($this->owner, null, 'Cansado');
        $this->end($this->owner, '2026-12-28T18:00:00Z')->assertSessionHasNoErrors();

        $entry = ItineraryEntry::query()->where('type', 'end')->sole();
        $this->assertSame('2026-12-28T18:00:00+00:00', $entry->ended_at?->toIso8601String());
        $this->assertNull($entry->body);
        $this->assertSame(1, $this->follower->notifications()->count());

        $this->actingAs($this->owner)->delete(route('itinerary-entries.destroy', $entry))->assertRedirect();
        $this->phase($this->owner, 'started');
    }

    public function test_undoing_the_start_also_undoes_the_end(): void
    {
        $this->end($this->owner);
        $this->end($this->companion);

        $this->actingAs($this->owner)->delete(route('itinerary-entries.destroy', $this->itinerary->startOf($this->owner)));

        $this->assertNull($this->itinerary->endOf($this->owner));
        $this->assertNotNull($this->itinerary->endOf($this->companion));
    }

    public function test_the_end_comes_after_the_start_and_not_in_the_future(): void
    {
        $this->end($this->owner, '2026-12-27T07:00:00Z')->assertSessionHasErrors('ended_at');
        $this->end($this->owner, '2026-12-29T13:00:00Z')->assertSessionHasErrors('ended_at');
        $this->assertNull($this->itinerary->endOf($this->owner));

        // No mesmo minuto conta, porque o formulário não tem segundos.
        $this->end($this->owner, '2026-12-27T08:00:00Z')->assertSessionHasNoErrors();
        $this->post(route('itineraries.start', $this->itinerary), ['started_at' => '2026-12-28T08:00:00Z'])->assertSessionHasErrors('started_at');
    }

    public function test_only_who_started_ends(): void
    {
        $this->end($this->follower)->assertForbidden();
        $this->end(User::factory()->create())->assertForbidden();

        $this->itinerary->startOf($this->companion)?->delete();
        $this->end($this->companion)->assertSessionHasErrors('ended_at');
    }

    public function test_strangers_do_not_see_the_end_of_a_public_route(): void
    {
        $this->itinerary->update(['visibility' => 'public']);
        $this->end($this->owner);
        $stranger = User::factory()->create();

        $this->actingAs($stranger)->get(route('itineraries.show', $this->itinerary))
            ->assertInertia(fn (Assert $page) => $page->where('crew', null)->has('itinerary.entries', 0));
        $this->post(route('itinerary-entries.comments.store', $this->itinerary->endOf($this->owner)), ['body' => 'Olá'])->assertForbidden();
    }

    public function test_reminders_stop_when_the_owner_ends_and_come_back_if_they_go_on(): void
    {
        $this->itinerary->stops()->save(new ItineraryStop([
            'itinerary_track_id' => $this->itinerary->stages()->where('day', 4)->sole()->id,
            'kind' => StopKind::Sleep, 'name' => 'Albergue', 'booking' => ItineraryStop::BOOKING_TODO, 'remind_on' => '2026-12-29',
        ]));
        $calendar = route('itineraries.plan.calendar', $this->itinerary);
        $this->assertStringContainsString('Reservar: Albergue', $this->actingAs($this->owner)->get($calendar)->getContent() ?: '');

        // O fim de um companheiro não mexe nos lembretes do dono.
        $this->end($this->companion);
        $this->owner->notifications()->delete();
        $this->end($this->owner);

        $this->artisan('james:lembretes')->assertSuccessful();
        $this->assertSame(0, $this->owner->notifications()->count());
        $this->assertStringNotContainsString('Albergue', $this->get($calendar)->getContent() ?: '');

        $this->itinerary->endOf($this->owner)?->delete();
        $this->artisan('james:lembretes');
        $this->assertSame('booking', $this->owner->notifications()->sole()->data['kind']);
    }

    public function test_the_app_ends_and_goes_on(): void
    {
        $url = '/api/itineraries/'.$this->itinerary->slug;
        $this->app['auth']->forgetGuards();
        $this->postJson("$url/end")->assertUnauthorized();

        Sanctum::actingAs($this->follower);
        $this->postJson("$url/end")->assertForbidden();

        Sanctum::actingAs($this->companion);
        $this->postJson("$url/end", ['reason' => 'Fico por aqui'])->assertOk()
            ->assertJsonPath('data.1.ended_at', '2026-12-29T12:00:00+00:00')
            ->assertJsonPath('data.0.ended_at', null);

        // As versões já instaladas não conhecem o tipo nem o aviso `end`.
        $this->getJson($url)
            ->assertJsonPath('data.entries.0.type', 'note')
            ->assertJsonPath('data.entries.0.ended_at', '2026-12-29T12:00:00+00:00');
        Sanctum::actingAs($this->owner);
        $this->getJson('/api/notifications')
            ->assertJsonPath('data.0.kind', 'entry')
            ->assertJsonPath('data.0.title', 'Terminou a rota')
            ->assertJsonPath('data.0.ended_at', '2026-12-29T12:00:00+00:00');

        Sanctum::actingAs($this->companion);
        $this->deleteJson("$url/end")->assertOk()->assertJsonPath('data.1.ended_at', null);
    }

    private function phase(User $user, string $phase): void
    {
        $this->actingAs($user)->get(route('itineraries.show', $this->itinerary))
            ->assertInertia(fn (Assert $page) => $page->where('header.phase', $phase));
    }

    /**
     * @return TestResponse<Response>
     */
    private function end(User $user, ?string $at = null, ?string $reason = null): TestResponse
    {
        return $this->actingAs($user)->post(route('itineraries.end', $this->itinerary), ['ended_at' => $at, 'reason' => $reason]);
    }
}
