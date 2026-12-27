<?php

namespace Tests\Feature\Pois;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MapLinkTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->create());
    }

    public function test_a_link_shared_from_the_phone_gives_only_the_name(): void
    {
        Http::fake(['maps.app.goo.gl/*' => Http::response('', 302, [
            'Location' => 'https://maps.google.com?q=S.+Sebasti%C3%A3o+da+Geira+-+Parque+de+Merendas,+EM535,+Chorense&ftid=0xd251ba89261cacf:0x8ed8ebd34e8c7d77&entry=gps',
        ])]);

        $this->getJson(route('pois.map-link', ['url' => 'https://maps.app.goo.gl/D1bGmhAFfBeZoxSaA?g_st=iw']))
            ->assertOk()
            ->assertExactJson(['name' => 'S. Sebastião da Geira - Parque de Merendas', 'lat' => null, 'lon' => null]);
    }

    /** @return array<string, array{string, string|null, float, float}> */
    public static function links(): array
    {
        return [
            // O `@` é o centro do mapa; o sítio está em !3d!4d.
            'computador' => ['https://www.google.com/maps/place/Torre+Eiffel/@48.80,2.20,17z/data=!3m1!4b1!4m6!8m2!3d48.8583701!4d2.2944813!16zL20', 'Torre Eiffel', 48.8583701, 2.2944813],
            'ponto largado' => ['https://maps.google.com/?q=41.732688,-8.261563', null, 41.732688, -8.261563],
            'apple' => ['https://maps.apple.com/?ll=41.73,-8.26&q=Capela', 'Capela', 41.73, -8.26],
        ];
    }

    #[DataProvider('links')]
    public function test_a_full_link_gives_the_name_and_the_place(string $url, ?string $name, float $lat, float $lon): void
    {
        $this->getJson(route('pois.map-link', ['url' => $url]))
            ->assertOk()
            ->assertExactJson(['name' => $name, 'lat' => $lat, 'lon' => $lon]);
    }

    public function test_other_addresses_are_never_opened(): void
    {
        foreach (['https://example.com/?q=41.7,-8.2', 'http://maps.app.goo.gl/x', 'https://google.com.example.org/maps', 'https://maps.app.goo.gl:8080/x', 'texto'] as $url) {
            $this->getJson(route('pois.map-link', ['url' => $url]))->assertUnprocessable();
        }
        Http::assertNothingSent();
    }
}
