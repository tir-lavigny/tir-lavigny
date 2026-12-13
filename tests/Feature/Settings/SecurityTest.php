<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Passkeys\Passkey;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SecurityTest extends TestCase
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

    private function createPasskey(User $user, string $name): Passkey
    {
        return $user->passkeys()->create([
            'name' => $name,
            'credential_id' => fake()->uuid(),
            'credential' => ['aaguid' => '00000000-0000-0000-0000-000000000000'],
        ]);
    }

    public function test_security_page_requires_a_recent_password_confirmation(): void
    {
        $this->actingAs($this->backOfficeUser())
            ->get(route('security.edit'))
            ->assertRedirect(route('password.confirm'));
    }

    public function test_security_page_loads_recovery_codes_only_on_demand(): void
    {
        $user = $this->backOfficeUser();

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('security.edit'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/Security')
                ->where('twoFactorConfirmedAt', $user->two_factor_confirmed_at->toIso8601String())
                ->missing('recoveryCodes')
                ->reloadOnly('recoveryCodes', fn (Assert $reload) => $reload
                    ->where('recoveryCodes', $user->recoveryCodes())
                )
            );
    }

    public function test_security_page_lists_only_the_users_own_passkeys(): void
    {
        $user = $this->backOfficeUser();
        $this->createPasskey($user, 'MacBook');
        $this->createPasskey(User::factory()->create(), 'Someone else');

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('security.edit'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('canManagePasskeys', true)
                ->has('passkeys', 1)
                ->where('passkeys.0.name', 'MacBook')
                ->missing('passkeys.0.credential')
            );
    }

    public function test_users_cannot_delete_another_users_passkey(): void
    {
        $user = $this->backOfficeUser();
        $passkey = $this->createPasskey(User::factory()->create(), 'Someone else');

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->delete(route('passkey.destroy', $passkey))
            ->assertForbidden();

        $this->assertModelExists($passkey);
    }

    public function test_disabling_two_factor_sends_the_user_back_to_the_setup_screen(): void
    {
        $user = $this->backOfficeUser();

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->delete(route('two-factor.disable'));

        $this->assertFalse($user->fresh()->hasEnabledTwoFactorAuthentication());
        $this->get(route('security.edit'))->assertRedirect(route('two-factor.setup'));
    }

    public function test_regenerating_recovery_codes_replaces_the_previous_ones(): void
    {
        $user = $this->backOfficeUser();
        $previousCodes = $user->recoveryCodes();

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->post(route('two-factor.regenerate-recovery-codes'))
            ->assertRedirect();

        $newCodes = $user->fresh()->recoveryCodes();
        $this->assertCount(8, $newCodes);
        $this->assertEmpty(array_intersect($previousCodes, $newCodes));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function twoFactorChangeProvider(): array
    {
        return [
            'disable' => ['delete', 'two-factor.disable'],
            'regenerate recovery codes' => ['post', 'two-factor.regenerate-recovery-codes'],
            'enable a new secret' => ['post', 'two-factor.enable'],
        ];
    }

    #[DataProvider('twoFactorChangeProvider')]
    public function test_two_factor_changes_require_a_recent_password_confirmation(string $method, string $routeName): void
    {
        $user = $this->backOfficeUser();
        $before = $user->only(['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at']);

        $this->actingAs($user)
            ->{$method}(route($routeName))
            ->assertRedirect(route('password.confirm'));

        $this->assertEquals($before, $user->fresh()->only(['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at']));
    }
}
