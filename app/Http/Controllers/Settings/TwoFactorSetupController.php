<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Fortify;

/**
 * Mandatory two-factor authentication setup.
 *
 * The screen walks the user through three steps; every mutation goes through
 * Fortify's own endpoints, which redirect back here:
 *  - "start": no secret yet, the user enables 2FA (POST two-factor.enable);
 *  - "scan": a pending secret is shown as QR code and plain text, the user
 *    confirms it with a code (POST two-factor.confirm);
 *  - "recovery": right after confirmation, the recovery codes are shown once.
 */
class TwoFactorSetupController extends Controller
{
    public function show(Request $request): Response|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->hasEnabledTwoFactorAuthentication()) {
            if ($request->session()->get('status') !== Fortify::TWO_FACTOR_AUTHENTICATION_CONFIRMED) {
                return redirect()->route('dashboard');
            }

            return Inertia::render('auth/TwoFactorSetup', [
                'step' => 'recovery',
                'recoveryCodes' => $user->recoveryCodes(),
            ]);
        }

        if ($user->two_factor_secret === null) {
            return Inertia::render('auth/TwoFactorSetup', [
                'step' => 'start',
            ]);
        }

        try {
            $secretKey = Fortify::currentEncrypter()->decrypt($user->two_factor_secret);
        } catch (DecryptException) {
            // A pending secret encrypted with another APP_KEY (key rotation, copied
            // database) can never be confirmed: discard it so the user starts over.
            $user->forceFill([
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
            ])->save();

            return Inertia::render('auth/TwoFactorSetup', [
                'step' => 'start',
            ]);
        }

        return Inertia::render('auth/TwoFactorSetup', [
            'step' => 'scan',
            'qrCodeSvg' => $user->twoFactorQrCodeSvg(),
            'otpauthUrl' => $user->twoFactorQrCodeUrl(),
            'secretKey' => $secretKey,
        ]);
    }
}
