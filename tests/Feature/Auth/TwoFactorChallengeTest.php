<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Fortify;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class TwoFactorChallengeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function backOfficeUser(): User
    {
        $user = User::factory()->create();
        $user->assignRole('editor');

        return $user;
    }

    private function currentCode(User $user): string
    {
        return app(Google2FA::class)->getCurrentOtp(
            Fortify::currentEncrypter()->decrypt($user->two_factor_secret)
        );
    }

    private function submitCredentials(User $user): void
    {
        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect(route('two-factor.login'));
    }

    public function test_users_with_two_factor_enabled_are_challenged_after_their_password(): void
    {
        $user = $this->backOfficeUser();

        $this->submitCredentials($user);

        $this->assertGuest();
        $this->get('/two-factor-challenge')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('auth/TwoFactorChallenge'));
    }

    public function test_challenge_screen_redirects_to_login_without_pending_credentials(): void
    {
        $this->get('/two-factor-challenge')->assertRedirect(route('login'));
    }

    public function test_users_can_complete_the_challenge_with_a_valid_code(): void
    {
        $user = $this->backOfficeUser();
        $this->submitCredentials($user);

        $this->post('/two-factor-challenge', ['code' => $this->currentCode($user)])
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($user);
    }

    public function test_users_can_complete_the_challenge_with_a_recovery_code_only_once(): void
    {
        $user = $this->backOfficeUser();
        $recoveryCode = $user->recoveryCodes()[0];
        $this->submitCredentials($user);

        $this->post('/two-factor-challenge', ['recovery_code' => $recoveryCode])
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($user);
        $this->assertNotContains($recoveryCode, $user->fresh()->recoveryCodes());
    }

    public function test_an_invalid_code_does_not_authenticate_the_user(): void
    {
        $user = $this->backOfficeUser();
        $this->submitCredentials($user);

        $this->post('/two-factor-challenge', ['code' => '000000'])
            ->assertRedirect(route('two-factor.login'))
            ->assertSessionHasErrors(['code' => __('The provided two factor authentication code was invalid.')]);

        $this->assertGuest();
    }

    public function test_users_without_backoffice_access_are_refused_before_the_challenge(): void
    {
        $user = User::factory()->create();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ])
            ->assertSessionHasErrors(['email' => __('auth.no_backoffice_access')])
            ->assertSessionMissing('login.id');

        $this->assertGuest();
    }

    public function test_challenge_attempts_are_rate_limited(): void
    {
        $user = $this->backOfficeUser();
        $this->submitCredentials($user);

        foreach (range(1, 5) as $attempt) {
            $this->post('/two-factor-challenge', ['code' => '000000'])->assertStatus(302);
        }

        $this->post('/two-factor-challenge', ['code' => $this->currentCode($user)])->assertStatus(429);
        $this->assertGuest();
    }

    public function test_a_code_cannot_be_used_twice(): void
    {
        $user = $this->backOfficeUser();
        $code = $this->currentCode($user);
        $this->submitCredentials($user);
        $this->post('/two-factor-challenge', ['code' => $code])
            ->assertRedirect(route('dashboard', absolute: false));
        $this->post(route('logout'));

        $this->submitCredentials($user);
        $this->post('/two-factor-challenge', ['code' => $code])
            ->assertSessionHasErrors(['code' => __('The provided two factor authentication code was invalid.')]);

        $this->assertGuest();
    }

    public function test_remember_me_is_kept_through_the_challenge(): void
    {
        $user = $this->backOfficeUser();
        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
            'remember' => true,
        ])->assertRedirect(route('two-factor.login'));

        $this->post('/two-factor-challenge', ['code' => $this->currentCode($user)])
            ->assertCookie(Auth::guard()->getRecallerName());

        $this->assertAuthenticatedAs($user);
    }

    public function test_resetting_the_password_does_not_bypass_the_challenge(): void
    {
        $user = $this->backOfficeUser();

        $this->post(route('password.update'), [
            'token' => Password::createToken($user),
            'email' => $user->email,
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])->assertRedirect(route('login'));
        $this->assertGuest();

        $this->post('/login', ['email' => $user->email, 'password' => 'new-password-123'])
            ->assertRedirect(route('two-factor.login'));
        $this->assertGuest();
    }
}
