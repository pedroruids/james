<?php

namespace Tests\Feature\Tracks;

use App\Models\Itinerary;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TrackExploreTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $query
     * @param  list<string>  $expected
     */
    #[DataProvider('filters')]
    public function test_the_list_and_the_map_follow_the_filters(array $query, array $expected): void
    {
        // Ponte de Lima fica em 41.767, -8.584.
        Track::factory()->along([[-8.60, 41.75, 0], [-8.55, 41.80, 0]])
            ->create(['name' => 'Volta a Ponte de Lima', 'activity_type' => 'mtb', 'distance_m' => 18000, 'elevation_gain_m' => 250]);
        Track::factory()->along([[-8.16, 41.72, 0], [-8.10, 41.80, 0]])
            ->create(['name' => 'Trilho do Gerês', 'distance_m' => 9000, 'elevation_gain_m' => 900]);
        Track::factory()->along([[-9.40, 38.79, 0], [-9.39, 38.80, 0]])
            ->create(['name' => 'Sintra 100%', 'distance_m' => 120000, 'elevation_gain_m' => null]);

        $this->get(route('tracks.index', $query))->assertInertia(fn (Assert $page) => $page
            ->where('tracks.data', fn ($tracks) => collect($tracks)->pluck('name')->sort()->values()->all() === $expected)
            ->where('starts', fn ($starts) => collect($starts)->pluck('name')->all() === $expected));
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: list<string>}>
     */
    public static function filters(): array
    {
        $all = ['Sintra 100%', 'Trilho do Gerês', 'Volta a Ponte de Lima'];

        return [
            'sem filtros' => [[], $all],
            'nome sem acentos' => [['q' => 'GERES'], ['Trilho do Gerês']],
            'nome com acentos' => [['q' => 'Gerês'], ['Trilho do Gerês']],
            'caracteres especiais' => [['q' => '0%'], ['Sintra 100%']],
            'atividade' => [['activity' => 'mtb'], ['Volta a Ponte de Lima']],
            'distância' => [['distance' => '10-25'], ['Volta a Ponte de Lima']],
            'distância sem máximo' => [['distance' => '100-'], ['Sintra 100%']],
            'subida' => [['climb' => '-300'], ['Volta a Ponte de Lima']],
            'zona' => [['near' => '41.767,-8.584', 'place' => 'Ponte de Lima'], ['Volta a Ponte de Lima']],
            'juntos' => [['distance' => '-25', 'climb' => '800-1500'], ['Trilho do Gerês']],
            'mal escritos' => [['activity' => 'voar', 'distance' => 'x', 'climb' => '-', 'near' => '99,999', 'mine' => 1], $all],
        ];
    }

    public function test_own_tracks_and_caminho_stages_can_be_told_apart(): void
    {
        $user = User::factory()->create();
        $mine = Track::factory()->for($user)->private()->create();
        $stage = Track::factory()->create();
        $caminhoId = DB::table('caminhos')->insertGetId([
            'slug' => 'teste', 'name' => 'Teste', 'starts_at' => 'A', 'ends_at' => 'B',
            'summary' => '', 'story' => '[]', 'guide' => '{}',
        ]);
        $plan = Itinerary::factory()->create();
        $plan->forceFill(['caminho_id' => $caminhoId, 'mode' => 'foot'])->save();
        $plan->addLeg($stage);

        $this->get(route('tracks.index'))->assertInertia(fn (Assert $page) => $page->has('starts', 1));

        $this->actingAs($user);
        $this->get(route('tracks.index'))->assertInertia(fn (Assert $page) => $page->has('starts', 2));
        $this->get(route('tracks.index', ['caminhos' => 0]))
            ->assertInertia(fn (Assert $page) => $page->has('starts', 1)->where('starts.0.id', $mine->id)->where('starts.0.activity_type', 'hiking')->has('tracks.data', 1));
        $this->get(route('tracks.index', ['mine' => 1]))
            ->assertInertia(fn (Assert $page) => $page->has('starts', 1)->where('starts.0.id', $mine->id));
    }

    public function test_a_track_picked_on_the_map_comes_with_its_line(): void
    {
        $track = Track::factory()->create();
        $private = Track::factory()->private()->create();

        $this->getJson(route('tracks.summary', $track))
            ->assertOk()
            ->assertJsonPath('id', $track->id)
            ->assertJsonPath('geometry.type', 'LineString');
        $this->getJson(route('tracks.summary', $private))->assertForbidden();
    }
}
