<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TwoFactorEnforcementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function editor(User $user): User
    {
        $user->assignRole('editor');

        return $user;
    }

    public function test_users_without_two_factor_are_sent_to_the_setup_screen(): void
    {
        $user = $this->editor(User::factory()->withoutTwoFactor()->create());

        $this->actingAs($user)
            ->get('/back-office/dashboard')
            ->assertRedirect(route('two-factor.setup'));
    }

    public function test_users_with_an_unconfirmed_secret_are_sent_to_the_setup_screen(): void
    {
        $user = $this->editor(User::factory()->unconfirmedTwoFactor()->create());

        $this->actingAs($user)
            ->get('/back-office/dashboard')
            ->assertRedirect(route('two-factor.setup'));
    }

    public function test_back_office_actions_are_blocked_until_two_factor_is_configured(): void
    {
        $user = $this->editor(User::factory()->withoutTwoFactor()->create());

        $this->actingAs($user)
            ->put('/back-office/settings/password', [
                'current_password' => 'password',
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ])
            ->assertRedirect(route('two-factor.setup'));

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_users_with_confirmed_two_factor_can_use_the_back_office(): void
    {
        $user = $this->editor(User::factory()->create());

        $this->actingAs($user)
            ->get('/back-office/dashboard')
            ->assertOk();
    }

    public function test_users_without_two_factor_can_still_reach_setup_and_logout(): void
    {
        $user = $this->editor(User::factory()->withoutTwoFactor()->create());

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('two-factor.setup'))
            ->assertOk();

        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest();
    }

    public function test_unverified_users_verify_their_email_before_setting_up_two_factor(): void
    {
        $user = $this->editor(User::factory()->unverified()->withoutTwoFactor()->create());

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertRedirect(route('verification.notice'));
        $this->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('two-factor.setup'))
            ->assertRedirect(route('verification.notice'));
        $this->get(route('verification.notice'))->assertOk();
    }
}
