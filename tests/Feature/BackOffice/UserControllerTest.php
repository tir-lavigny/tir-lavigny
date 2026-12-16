<?php

namespace Tests\Feature\BackOffice;

use App\Mail\UserCreated;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Passkeys\Passkey;
use RuntimeException;
use Tests\TestCase;

class UserControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin);
    }

    private function storeSession(string $id, User $user): void
    {
        DB::table('sessions')->insert([
            'id' => $id,
            'user_id' => $user->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
            'payload' => '',
            'last_activity' => now()->getTimestamp(),
        ]);
    }

    private function createPasskey(User $user): Passkey
    {
        return $user->passkeys()->create([
            'name' => 'MacBook',
            'credential_id' => fake()->uuid(),
            'credential' => ['aaguid' => '00000000-0000-0000-0000-000000000000'],
        ]);
    }

    public function test_index_searches_users_without_accents(): void
    {
        User::factory()->create(['name' => 'Élodie Martin']);
        User::factory()->create(['name' => 'Zoe Bernard']);

        $response = $this->get(route('bo.users.index', ['search' => 'elodie']));

        $response->assertInertia(fn (Assert $page) => $page
            ->has('paginatedUsers.data', 1)
            ->where('paginatedUsers.data.0.name', 'Élodie Martin')
            ->where('filters.search', 'elodie')
        );
    }

    public function test_admin_can_reset_the_two_factor_authentication_of_a_user(): void
    {
        $user = User::factory()->create();
        $passkey = $this->createPasskey($user);
        $otherUsersPasskey = $this->createPasskey(User::factory()->create());

        $this->post(route('bo.users.two-factor.reset', $user))->assertRedirect()->assertSessionHas('success');

        $user->refresh();
        $this->assertNull($user->two_factor_secret);
        $this->assertNull($user->two_factor_recovery_codes);
        $this->assertNull($user->two_factor_confirmed_at);
        $this->assertModelMissing($passkey);
        $this->assertModelExists($otherUsersPasskey);
    }

    public function test_resetting_two_factor_signs_the_user_out_of_every_device(): void
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->create(['remember_token' => 'remembered-on-the-lost-device']);
        $otherUser = User::factory()->create();
        $this->storeSession('lost-phone', $user);
        $this->storeSession('laptop', $user);
        $this->storeSession('someone-else', $otherUser);

        $this->post(route('bo.users.two-factor.reset', $user))->assertRedirect();

        $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);
        $this->assertDatabaseHas('sessions', ['id' => 'someone-else', 'user_id' => $otherUser->id]);
        $this->assertNotSame('remembered-on-the-lost-device', $user->fresh()->getRememberToken());
    }

    public function test_resetting_two_factor_still_invalidates_remember_me_when_sessions_cannot_be_listed(): void
    {
        $this->assertSame('array', config('session.driver'));
        Log::spy();
        $user = User::factory()->create(['remember_token' => 'remembered-on-the-lost-device']);

        $this->post(route('bo.users.two-factor.reset', $user))->assertRedirect();

        $this->assertFalse($user->fresh()->hasEnabledTwoFactorAuthentication());
        $this->assertNotSame('remembered-on-the-lost-device', $user->fresh()->getRememberToken());
        Log::shouldHaveReceived('warning')->with(
            'Open sessions not revoked: the session driver cannot list them per user',
            ['user_id' => $user->id, 'session_driver' => 'array'],
        );
    }

    public function test_users_without_edit_permission_cannot_reset_two_factor_authentication(): void
    {
        $editor = User::factory()->create();
        $editor->assignRole('editor');
        $user = User::factory()->create();

        $this->actingAs($editor)
            ->post(route('bo.users.two-factor.reset', $user))
            ->assertForbidden();

        $this->assertTrue($user->fresh()->hasEnabledTwoFactorAuthentication());
    }

    public function test_user_listing_exposes_two_factor_status_but_not_secrets(): void
    {
        $this->get(route('bo.users.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('paginatedUsers.data.0.two_factor_confirmed_at')
                ->missing('paginatedUsers.data.0.two_factor_secret')
                ->missing('paginatedUsers.data.0.two_factor_recovery_codes')
            );
    }

    public function test_admin_can_create_a_user_who_receives_a_temporary_password(): void
    {
        Mail::fake();

        $response = $this->post(route('bo.users.store'), [
            'name' => 'Nouvel Utilisateur',
            'email' => 'nouveau@example.com',
            'roles' => ['editor'],
        ]);

        $user = User::where('email', 'nouveau@example.com')->firstOrFail();
        $response->assertRedirect(route('bo.users.show', $user->id));
        $this->assertTrue($user->hasRole('editor'));
        $this->assertNotNull($user->email_verified_at);
        $this->assertFalse($user->hasEnabledTwoFactorAuthentication());
        Mail::assertSent(UserCreated::class, fn (UserCreated $mail): bool => $mail->hasTo('nouveau@example.com')
            && Hash::check($mail->password, $user->password));
    }

    public function test_creating_a_user_requires_a_name_an_email_and_roles(): void
    {
        $this->post(route('bo.users.store'), [])
            ->assertSessionHasErrors(['name', 'email', 'roles']);

        $this->assertDatabaseCount('users', 1);
    }

    public function test_users_without_create_permission_cannot_create_users(): void
    {
        $editor = User::factory()->create();
        $editor->assignRole('editor');

        $this->actingAs($editor)
            ->post(route('bo.users.store'), [
                'name' => 'Nouvel Utilisateur',
                'email' => 'nouveau@example.com',
                'roles' => ['editor'],
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'nouveau@example.com']);
    }

    public function test_the_user_is_created_even_when_the_welcome_email_cannot_be_sent(): void
    {
        Exceptions::fake();
        Mail::shouldReceive('to')->andThrow(new RuntimeException('SMTP down'));

        $this->post(route('bo.users.store'), [
            'name' => 'Nouvel Utilisateur',
            'email' => 'nouveau@example.com',
            'roles' => ['editor'],
        ])->assertRedirect()->assertSessionHas('warning')->assertSessionMissing('success');

        $this->assertDatabaseHas('users', ['email' => 'nouveau@example.com']);
        Exceptions::assertReported(RuntimeException::class);
    }

    public function test_welcome_email_announces_two_factor_and_links_the_administrator(): void
    {
        config(['app.user.email' => 'admin@example.com']);
        $user = User::factory()->make(['name' => '<script>alert(1)</script>']);

        $html = (new UserCreated($user, 'temporary-password'))->render();

        $this->assertStringContainsString("configurer l'authentification à deux facteurs", $html);
        $this->assertStringContainsString('mailto:admin@example.com', $html);
        $this->assertStringContainsString('temporary-password', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
    }

    public function test_after_a_reset_the_user_signs_in_without_a_code_and_must_set_up_two_factor_again(): void
    {
        $user = User::factory()->create();
        $user->assignRole('editor');

        $this->post(route('bo.users.two-factor.reset', $user));
        $this->post(route('logout'));

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($user);
        $this->get(route('dashboard'))->assertRedirect(route('two-factor.setup'));
    }

    public function test_deleting_a_user_also_deletes_their_passkeys(): void
    {
        $user = User::factory()->create();
        $passkey = $this->createPasskey($user);

        $this->delete(route('bo.users.destroy', $user->id))->assertRedirect(route('bo.users.index'));

        $this->assertModelMissing($user);
        $this->assertModelMissing($passkey);
    }
}
