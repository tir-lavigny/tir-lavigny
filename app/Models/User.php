<?php

namespace App\Models;

use App\Enums\AppAccess;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;
use Throwable;

/**
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 */
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    /**
     * Send the password reset notification.
     *
     * Delivery failures are reported but never surfaced: an error only
     * happening for existing accounts would reveal which emails are registered.
     *
     * @param  string  $token
     */
    public function sendPasswordResetNotification($token): void
    {
        try {
            parent::sendPasswordResetNotification($token);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    public function canAccessApp(AppAccess $app): bool
    {
        return $this->can($app->value);
    }

    /**
     * Statc method to get members matching a role name.
     *
     * @return Collection<int, User>
     */
    private static function getMembersByRole(string $roleName): Collection
    {
        return self::role($roleName)->get();
    }

    /** @return array<string> */
    public static function getMemberRegistrationEmails(): array
    {
        $candidates = self::getMembersByRole('get member registration mails');
        if ($candidates->isEmpty()) {
            $candidates = self::where('email', config('app.user.email'))->get();
        }

        return $candidates->pluck('email')->toArray();
    }

    /** @return array<string> */
    public static function getRegisterCloseOperatingDayRemarkEmails(): array
    {
        $candidates = self::getMembersByRole('get register close operating day remark');
        if ($candidates->isEmpty()) {
            $candidates = self::where('email', config('app.user.email'))->get();
        }

        return $candidates->pluck('email')->toArray();
    }
}
