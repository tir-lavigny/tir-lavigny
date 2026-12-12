<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Fortify;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class TwoFactorSetupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function userWithoutTwoFactor(): User
    {
        $user = User::factory()->withoutTwoFactor()->create();
        $user->assignRole('editor');

        return $user;
    }

    private function actingWithConfirmedPassword(User $user): static
    {
        return $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);
    }

    private function secretOf(User $user): string
    {
        return Fortify::currentEncrypter()->decrypt($user->fresh()->two_factor_secret);
    }

    public function test_setup_requires_a_recent_password_confirmation(): void
    {
        $user = $this->userWithoutTwoFactor();

        $this->actingAs($user)
            ->get(route('two-factor.setup'))
            ->assertRedirect(route('password.confirm'));
    }

    public function test_logging_in_with_a_password_counts_as_a_recent_confirmation(): void
    {
        $user = $this->userWithoutTwoFactor();

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);

        $this->get(route('two-factor.setup'))->assertOk();

        $this->travel(config('auth.password_timeout') + 1)->seconds();

        $this->get(route('two-factor.setup'))->assertRedirect(route('password.confirm'));
    }

    public function test_setup_starts_with_the_start_step_when_no_secret_exists(): void
    {
        $user = $this->userWithoutTwoFactor();

        $this->actingWithConfirmedPassword($user)
            ->get(route('two-factor.setup'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/TwoFactorSetup')
                ->where('step', 'start')
                ->missing('secretKey')
            );
    }

    public function test_enabling_two_factor_shows_the_qr_code_and_the_plain_secret(): void
    {
        $user = $this->userWithoutTwoFactor();

        $this->actingWithConfirmedPassword($user)
            ->from(route('two-factor.setup'))
            ->post(route('two-factor.enable'))
            ->assertRedirect(route('two-factor.setup'));

        $this->get(route('two-factor.setup'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/TwoFactorSetup')
                ->where('step', 'scan')
                ->where('secretKey', $this->secretOf($user))
                ->where('qrCodeSvg', fn (string $svg) => str_contains($svg, '<svg'))
                ->where('otpauthUrl', fn (string $url) => str_starts_with($url, 'otpauth://totp/')
                    && str_contains($url, 'secret='.$this->secretOf($user)))
            );
    }

    public function test_a_pending_secret_survives_reloading_the_setup_screen(): void
    {
        $user = User::factory()->unconfirmedTwoFactor()->create();
        $user->assignRole('editor');
        $secret = $this->secretOf($user);

        $this->actingWithConfirmedPassword($user)->get(route('two-factor.setup'));
        $this->get(route('two-factor.setup'))
            ->assertInertia(fn (Assert $page) => $page->where('secretKey', $secret));
    }

    public function test_confirming_with_a_valid_code_shows_the_recovery_codes_then_unlocks_the_back_office(): void
    {
        $user = User::factory()->unconfirmedTwoFactor()->create();
        $user->assignRole('editor');
        $code = app(Google2FA::class)->getCurrentOtp($this->secretOf($user));

        $this->actingWithConfirmedPassword($user)
            ->from(route('two-factor.setup'))
            ->post(route('two-factor.confirm'), ['code' => $code])
            ->assertRedirect(route('two-factor.setup'));

        $this->get(route('two-factor.setup'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('step', 'recovery')
                ->where('recoveryCodes', $user->fresh()->recoveryCodes())
            );

        $this->assertTrue($user->fresh()->hasEnabledTwoFactorAuthentication());
        $this->get('/back-office/dashboard')->assertOk();
    }

    public function test_confirming_with_an_invalid_code_keeps_two_factor_unconfirmed(): void
    {
        $user = User::factory()->unconfirmedTwoFactor()->create();
        $user->assignRole('editor');

        $this->actingWithConfirmedPassword($user)
            ->from(route('two-factor.setup'))
            ->post(route('two-factor.confirm'), ['code' => '000000'])
            ->assertRedirect(route('two-factor.setup'))
            ->assertSessionHasErrorsIn('confirmTwoFactorAuthentication', [
                'code' => __('The provided two factor authentication code was invalid.'),
            ]);

        $this->assertNull($user->fresh()->two_factor_confirmed_at);
    }

    public function test_users_who_already_configured_two_factor_are_sent_to_the_dashboard(): void
    {
        $user = User::factory()->create();
        $user->assignRole('editor');

        $this->actingWithConfirmedPassword($user)
            ->get(route('two-factor.setup'))
            ->assertRedirect(route('dashboard'));
    }

    public function test_a_pending_secret_that_cannot_be_decrypted_is_discarded(): void
    {
        $user = $this->userWithoutTwoFactor();
        $user->forceFill([
            'two_factor_secret' => 'encrypted-with-another-app-key',
            'two_factor_recovery_codes' => 'encrypted-with-another-app-key',
        ])->save();

        $this->actingWithConfirmedPassword($user)
            ->get(route('two-factor.setup'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/TwoFactorSetup')
                ->where('step', 'start')
            );

        $this->assertNull($user->fresh()->two_factor_secret);
        $this->assertNull($user->fresh()->two_factor_recovery_codes);
    }
}
