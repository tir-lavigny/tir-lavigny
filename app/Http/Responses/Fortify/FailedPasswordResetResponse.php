<?php

namespace App\Http\Responses\Fortify;

use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\FailedPasswordResetResponse as FailedPasswordResetResponseContract;
use Laravel\Fortify\Fortify;

/**
 * Reports every failed password reset as an invalid token, so the response
 * never reveals whether an account exists.
 */
class FailedPasswordResetResponse implements FailedPasswordResetResponseContract
{
    /**
     * @param  Request  $request
     *
     * @throws ValidationException
     */
    public function toResponse($request): never
    {
        throw ValidationException::withMessages([
            Fortify::email() => [__('passwords.token')],
        ]);
    }
}
