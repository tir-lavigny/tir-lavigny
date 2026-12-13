<?php

namespace App\Providers;

use App\Actions\Fortify\AuthenticateBackOfficeUser;
use App\Actions\Fortify\MarkPasswordAsConfirmed;
use App\Actions\Fortify\ResetUserPassword;
use App\Enums\AppAccess;
use App\Http\Responses\Fortify\FailedPasswordResetResponse;
use App\Http\Responses\Fortify\PasswordResetLinkRequestedResponse;
use App\Models\User;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Inertia\Inertia;
use Laravel\Fortify\Actions\AttemptToAuthenticate;
use Laravel\Fortify\Actions\CanonicalizeUsername;
use Laravel\Fortify\Actions\EnsureLoginIsNotThrottled;
use Laravel\Fortify\Actions\PrepareAuthenticatedSession;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\FailedPasswordResetResponse as FailedPasswordResetResponseContract;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\LoginRateLimiter;
use Laravel\Passkeys\Passkeys;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(SuccessfulPasswordResetLinkRequestResponse::class, PasswordResetLinkRequestedResponse::class);
        $this->app->singleton(FailedPasswordResetLinkRequestResponse::class, PasswordResetLinkRequestedResponse::class);
        $this->app->singleton(FailedPasswordResetResponseContract::class, FailedPasswordResetResponse::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureActions();
        $this->configureAuthentication();
        $this->configureViews();
        $this->configureRateLimiting();
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
    }

    /**
     * Configure how users are authenticated.
     *
     * Only back-office users may sign in to the web application, whatever the
     * method (password or passkey). The login pipeline mirrors Fortify's
     * default one but always keeps the per email|ip lockout, on top of the
     * per-IP "login" limiter applied to the route.
     */
    private function configureAuthentication(): void
    {
        Fortify::authenticateUsing(new AuthenticateBackOfficeUser);

        Fortify::authenticateThrough(fn (Request $request): array => array_values(array_filter([
            EnsureLoginIsNotThrottled::class,
            config('fortify.lowercase_usernames') ? CanonicalizeUsername::class : null,
            RedirectIfTwoFactorAuthenticatable::class,
            AttemptToAuthenticate::class,
            PrepareAuthenticatedSession::class,
            MarkPasswordAsConfirmed::class,
        ])));

        Passkeys::authorizeLoginUsing(
            fn (Request $request, mixed $user): bool => $user instanceof User && $user->canAccessApp(AppAccess::BackOffice),
        );

        Event::listen(function (Lockout $event): void {
            Log::warning('Login locked out', [
                'email_hash' => hash('sha256', strtolower((string) $event->request->input(Fortify::username()))),
                'ip' => $event->request->ip(),
                'retry_after' => app(LoginRateLimiter::class)->availableIn($event->request),
            ]);
        });
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/Login', [
            'canResetPassword' => Features::enabled(Features::resetPasswords()),
            'status' => $request->session()->get('status'),
        ]));

        Fortify::requestPasswordResetLinkView(fn (Request $request) => Inertia::render('auth/ForgotPassword', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('auth/ResetPassword', [
            'email' => $request->email,
            'token' => $request->route('token'),
        ]));

        Fortify::verifyEmailView(fn (Request $request) => Inertia::render('auth/VerifyEmail', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::confirmPasswordView(fn () => Inertia::render('auth/ConfirmPassword'));

        Fortify::twoFactorChallengeView(fn () => Inertia::render('auth/TwoFactorChallenge'));
    }

    /**
     * Configure the rate limiters used by Fortify routes.
     *
     * The "login", "confirm-password", "forgot-password" and "reset-password"
     * limiters are shared with the rest of the application and defined in
     * AppServiceProvider.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('two-factor', fn (Request $request) => [
            Limit::perMinute(5)->by($request->session()->get('login.id')),
        ]);

        RateLimiter::for('passkeys', fn (Request $request) => [
            Limit::perMinute(10)->by(
                ($request->input('credential.id') ?: $request->session()->getId()).'|'.$request->ip(),
            ),
        ]);
    }
}
