<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\RecoveryCode;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * Two-factor authentication is mandatory for back-office users, so users
     * have a confirmed authenticator by default.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            ...$this->twoFactorAttributes(),
            'two_factor_confirmed_at' => now(),
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Indicate that the user has not configured two-factor authentication yet.
     */
    public function withoutTwoFactor(): static
    {
        return $this->state(fn (array $attributes) => [
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ]);
    }

    /**
     * Indicate that the user started the two-factor setup but never confirmed it.
     */
    public function unconfirmedTwoFactor(): static
    {
        return $this->state(fn (array $attributes) => [
            ...$this->twoFactorAttributes(),
            'two_factor_confirmed_at' => null,
        ]);
    }

    /**
     * Encrypted two-factor secret and recovery codes, as Fortify stores them.
     *
     * @return array{two_factor_secret: string, two_factor_recovery_codes: string}
     */
    private function twoFactorAttributes(): array
    {
        $secret = app(TwoFactorAuthenticationProvider::class)->generateSecretKey();

        return [
            'two_factor_secret' => Fortify::currentEncrypter()->encrypt($secret),
            'two_factor_recovery_codes' => Fortify::currentEncrypter()->encrypt(json_encode(
                Collection::times(8, fn (): string => RecoveryCode::generate())->all()
            )),
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
