<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Features;
use Laravel\Passkeys\Passkey;

class SecurityController extends Controller
{
    /**
     * Show the user's security settings page (two-factor authentication and passkeys).
     */
    public function edit(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        $canManagePasskeys = Features::canManagePasskeys();

        return Inertia::render('settings/Security', [
            'twoFactorConfirmedAt' => $user->two_factor_confirmed_at?->toIso8601String(),
            'recoveryCodes' => Inertia::optional(fn (): array => $user->recoveryCodes()),
            'canManagePasskeys' => $canManagePasskeys,
            'passkeys' => $canManagePasskeys
                ? $user->passkeys()
                    ->select(['id', 'name', 'credential', 'created_at', 'last_used_at'])
                    ->latest()
                    ->get()
                    ->map(fn (Passkey $passkey): array => [
                        'id' => $passkey->id,
                        'name' => $passkey->name,
                        'authenticator' => $passkey->authenticator,
                        'created_at_diff' => $passkey->created_at?->diffForHumans(),
                        'last_used_at_diff' => $passkey->last_used_at?->diffForHumans(),
                    ])
                    ->values()
                    ->all()
                : [],
        ]);
    }
}
