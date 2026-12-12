<?php

namespace App\Actions\Fortify;

use App\Enums\AppAccess;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Fortify;

/**
 * Resolves the user for a back-office login attempt.
 *
 * Fortify runs this callback before deciding whether to show the two-factor
 * challenge, so users without back-office access are rejected up front.
 */
class AuthenticateBackOfficeUser
{
    /**
     * Fortify runs this callback inside a timebox, so a failed login takes the
     * same time whether or not the email belongs to an account.
     *
     * @throws ValidationException
     */
    public function __invoke(Request $request): ?User
    {
        $credentials = [
            Fortify::username() => (string) $request->input(Fortify::username()),
            'password' => (string) $request->input('password'),
        ];

        $provider = Auth::guard(config('fortify.guard'))->getProvider();
        $user = $provider->retrieveByCredentials($credentials);

        if (! $user instanceof User || ! $provider->validateCredentials($user, $credentials)) {
            Log::warning('Login failed', [
                'email_hash' => hash('sha256', strtolower($credentials[Fortify::username()])),
                'ip' => $request->ip(),
            ]);

            return null;
        }

        if (config('hashing.rehash_on_login', true)) {
            $provider->rehashPasswordIfRequired($user, $credentials);
        }

        if (! $user->canAccessApp(AppAccess::BackOffice)) {
            throw ValidationException::withMessages([
                Fortify::username() => __('auth.no_backoffice_access'),
            ]);
        }

        return $user;
    }
}
