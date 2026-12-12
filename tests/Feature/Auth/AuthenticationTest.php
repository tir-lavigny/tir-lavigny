<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_login_screen_can_be_rendered()
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
    }

    public function test_users_can_authenticate_using_the_login_screen()
    {
        $user = User::factory()->withoutTwoFactor()->create();
        $user->assignRole('editor');

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_users_without_backoffice_access_cannot_authenticate()
    {
        $user = User::factory()->create();

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertGuest();
        $response->assertSessionHasErrors(['email' => __('auth.no_backoffice_access')]);
    }

    public function test_users_can_authenticate_with_a_differently_cased_email()
    {
        $user = User::factory()->withoutTwoFactor()->create(['email' => 'editor@example.com']);
        $user->assignRole('editor');

        $this->post('/login', [
            'email' => 'Editor@Example.com',
            'password' => 'password',
        ])->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($user);
    }

    public function test_login_is_locked_out_after_five_failed_attempts_for_the_same_email()
    {
        $user = User::factory()->create();
        $user->assignRole('editor');

        foreach (range(1, 5) as $attempt) {
            $this->post('/login', [
                'email' => $user->email,
                'password' => 'wrong-password',
            ])->assertSessionHasErrors(['email' => __('auth.failed')]);
        }

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertGuest();
        $response->assertSessionHasErrors('email');
        $this->assertStringContainsString(
            str(__('auth.throttle'))->before(':seconds')->toString(),
            session('errors')->first('email'),
        );
    }

    public function test_users_can_not_authenticate_with_invalid_password()
    {
        $user = User::factory()->create();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
    }

    public function test_users_without_backoffice_access_cannot_visit_backoffice()
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/back-office/dashboard')
            ->assertForbidden();
    }

    public function test_users_can_logout()
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/logout');

        $this->assertGuest();
        $response->assertRedirect('/');
    }

    public function test_failed_logins_are_padded_so_their_duration_does_not_reveal_registered_emails(): void
    {
        Sleep::fake();

        $this->post('/login', ['email' => 'nobody@example.com', 'password' => 'password'])
            ->assertSessionHasErrors('email');

        Sleep::assertSleptTimes(1);
    }

    public function test_successful_logins_are_not_delayed(): void
    {
        Sleep::fake();
        $user = User::factory()->withoutTwoFactor()->create();
        $user->assignRole('editor');

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);

        $this->assertAuthenticatedAs($user);
        Sleep::assertNeverSlept();
    }
}
