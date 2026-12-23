<?php

namespace Tests\Feature\Api;

use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class MobileAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_app_exchanges_credentials_for_a_token(): void
    {
        $user = User::factory()->create(['email' => 'ana@example.com']);
        Track::factory()->for($user)->create();

        $token = $this->login('Ana@example.com')
            ->assertCreated()
            ->assertJsonPath('user.id', $user->id)
            ->json('token');

        $this->withToken($token)->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('data.email', 'ana@example.com')
            ->assertJsonPath('data.stats.tracks', 1)
            ->assertJsonPath('data.unread_notifications', 0);
    }

    public function test_wrong_credentials_and_unverified_emails_are_refused(): void
    {
        User::factory()->create(['email' => 'ana@example.com']);
        User::factory()->unverified()->create(['email' => 'rui@example.com']);

        $this->login('ana@example.com', 'errada')->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->login('ninguem@example.com')->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->login('rui@example.com')->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertSame(0, PersonalAccessToken::query()->count());
    }

    public function test_login_attempts_are_limited(): void
    {
        User::factory()->create(['email' => 'ana@example.com']);

        for ($i = 0; $i < 5; $i++) {
            $this->login('ana@example.com', 'errada')->assertUnprocessable();
        }

        $this->login('ana@example.com')->assertTooManyRequests();
    }

    public function test_two_factor_accounts_need_a_code(): void
    {
        $user = User::factory()->withTwoFactor()->create([
            'email' => 'ana@example.com',
            'two_factor_secret' => encrypt('ABCDEFGHIJKLMNOP'),
        ]);

        $this->login('ana@example.com')->assertUnprocessable()->assertJsonPath('two_factor', true);
        $this->login('ana@example.com', code: '000000')->assertUnprocessable()->assertJsonPath('two_factor', true);
        $this->login('ana@example.com', code: 'recovery-code-1')->assertCreated();

        // Um código de recuperação só serve uma vez.
        $this->assertNotContains('recovery-code-1', $user->fresh()->recoveryCodes());
    }

    public function test_leaving_revokes_only_this_phone(): void
    {
        $user = User::factory()->create();
        $user->createToken('Tablet');
        $token = $user->createToken('Telemóvel')->plainTextToken;

        $this->withToken($token)->deleteJson('/api/auth/token')->assertNoContent();

        $this->assertSame(['Tablet'], $user->tokens()->pluck('name')->all());
        Auth::forgetGuards();
        $this->withToken($token)->getJson('/api/me')->assertUnauthorized();
    }

    public function test_changing_the_password_ends_the_app_sessions(): void
    {
        $user = User::factory()->create();
        $user->createToken('Telemóvel');

        $user->update(['name' => 'Outro nome']);
        $this->assertSame(1, $user->tokens()->count());

        $user->update(['password' => 'nova-palavra-passe']);
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_a_token_shows_private_tracks_on_public_endpoints(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->private()->for($user)->create();

        $this->getJson('/api/tracks')->assertJsonCount(0, 'data');
        Auth::forgetGuards();

        $this->withToken($user->createToken('Telemóvel')->plainTextToken);
        $this->getJson('/api/tracks?mine=1')->assertJsonCount(1, 'data');
        $this->getJson("/api/tracks/{$track->id}")->assertOk()->assertJsonPath('meta.can_seal', false);
    }

    /**
     * @return TestResponse<Response>
     */
    private function login(string $email, string $password = 'password', ?string $code = null): TestResponse
    {
        return $this->postJson('/api/auth/token', [
            'email' => $email, 'password' => $password, 'device_name' => 'Telemóvel', 'code' => $code,
        ]);
    }
}
