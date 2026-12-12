<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Laravel\Passkeys\Passkey;
use Laravel\Passkeys\Passkeys;
use Tests\TestCase;

class PasskeyLoginAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function passkeyOf(User $user): Passkey
    {
        return (new Passkey)->setRelation('user', $user);
    }

    public function test_back_office_users_may_sign_in_with_a_passkey(): void
    {
        $user = User::factory()->create();
        $user->assignRole('editor');

        $this->assertTrue(Passkeys::allowsLogin(new Request, $this->passkeyOf($user)));
    }

    public function test_users_without_back_office_access_may_not_sign_in_with_a_passkey(): void
    {
        $user = User::factory()->create();

        $this->assertFalse(Passkeys::allowsLogin(new Request, $this->passkeyOf($user)));
    }
}
