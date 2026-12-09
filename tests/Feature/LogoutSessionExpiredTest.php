<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LogoutSessionExpiredTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->bind(ValidateCsrfToken::class, fn ($app) => new class($app, $app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
    }

    public function test_expired_logout_form_redirects_to_login_with_a_one_time_notice(): void
    {
        $this->post(route('logout'), ['_token' => 'expired-token'])
            ->assertRedirect(route('login'))
            ->assertSessionHas('logout_session_expired', true);

        $this->get(route('login'))->assertOk()->assertSee('Sesi Anda sudah berakhir. Silakan masuk kembali.');
        $this->get(route('login'))->assertOk()->assertDontSee('Sesi Anda sudah berakhir. Silakan masuk kembali.');
    }

    public function test_invalid_tokens_still_return_419_for_other_requests_and_active_sessions(): void
    {
        $this->post(route('login'), ['_token' => 'expired-token'])->assertStatus(419);
        $this->postJson(route('logout'), ['_token' => 'expired-token'])->assertStatus(419);

        $user = User::factory()->create();
        $this->actingAs($user)->post(route('logout'), ['_token' => 'expired-token'])->assertStatus(419);
        $this->assertAuthenticatedAs($user);
    }
}
